<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveQuota;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LeaveAndQuotaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
    }

    public function test_leave_validation_overlap_holiday_and_quota_exhaustion(): void
    {
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();
        $budi = Employee::where('user_id', $budiUser->id)->firstOrFail();

        Sanctum::actingAs($budiUser);

        $this->getJson('/api/v1/leave-quotas/me')
            ->assertOk()
            ->assertJsonPath('data.remaining_days', 12);

        // Pure weekend (Saturday-Sunday) => 0 effective work days
        $saturday = CarbonImmutable::now('Asia/Jakarta')->next('Saturday');
        $sunday = $saturday->addDay();

        $this->postJson('/api/v1/leave-requests', [
            'type' => 'annual_leave',
            'start_date' => $saturday->format('Y-m-d'),
            'end_date' => $sunday->format('Y-m-d'),
            'reason' => 'Pengajuan di akhir pekan',
        ])->assertStatus(422)->assertJsonPath('error_code', 'NO_EFFECTIVE_WORK_DAYS');

        // Submit exceeding quota (set remaining to 1 day)
        LeaveQuota::where('employee_id', $budi->id)->update(['used_days' => 11]);
        $monday = CarbonImmutable::now('Asia/Jakarta')->next('Monday');
        $tuesday = $monday->addDay();

        $this->postJson('/api/v1/leave-requests', [
            'type' => 'annual_leave',
            'start_date' => $monday->format('Y-m-d'),
            'end_date' => $tuesday->format('Y-m-d'),
            'reason' => 'Melebihi sisa kuota cuti',
        ])->assertStatus(422)->assertJsonPath('error_code', 'INSUFFICIENT_LEAVE_QUOTA');

        // Restore quota and submit valid request
        LeaveQuota::where('employee_id', $budi->id)->update(['used_days' => 0]);

        $this->postJson('/api/v1/leave-requests', [
            'type' => 'annual_leave',
            'start_date' => $monday->format('Y-m-d'),
            'end_date' => $tuesday->format('Y-m-d'),
            'reason' => 'Cuti tahunan dua hari',
        ])->assertStatus(201);

        // Overlapping submission rejected
        $this->postJson('/api/v1/leave-requests', [
            'type' => 'permit',
            'start_date' => $tuesday->format('Y-m-d'),
            'end_date' => $tuesday->addDay()->format('Y-m-d'),
            'reason' => 'Tanggal bertumpukan dengan cuti',
        ])->assertStatus(422)->assertJsonPath('error_code', 'DATE_OVERLAP');
    }

    public function test_sick_leave_attachment_idor_and_no_quota_deduction(): void
    {
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();
        $sitiUser = User::where('email', 'siti.aminah@company.co.id')->firstOrFail();
        $admin = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();

        $monday = CarbonImmutable::now('Asia/Jakarta')->next('Monday');

        Sanctum::actingAs($budiUser);
        $submit = $this->post('/api/v1/leave-requests', [
            'type' => 'sick',
            'start_date' => $monday->format('Y-m-d'),
            'end_date' => $monday->format('Y-m-d'),
            'reason' => 'Demam tinggi perlu istirahat',
            'attachment' => UploadedFile::fake()->image('surat_dokter.png', 600, 600),
        ], ['Accept' => 'application/json']);

        $submit->assertStatus(201)->assertJsonPath('data.has_attachment', true);
        $leaveId = $submit->json('data.id');

        // Anti-IDOR: Siti cannot view Budi's attachment
        Sanctum::actingAs($sitiUser);
        $this->get("/api/v1/leave-requests/{$leaveId}/attachment")->assertStatus(403);

        // Budi & Admin can view attachment
        Sanctum::actingAs($budiUser);
        $this->get("/api/v1/leave-requests/{$leaveId}/attachment")->assertOk();

        // Admin approves sick leave => does not deduct annual leave quota
        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/leave-requests/{$leaveId}/approve")->assertOk();

        $quota = LeaveQuota::where('employee_id', $budiUser->employee->id)
            ->where('year', (int) $monday->format('Y'))
            ->firstOrFail();
        $this->assertEquals(0, $quota->used_days);

        // Attendance synced with status 'sick'
        $this->assertTrue(
            Attendance::where('employee_id', $budiUser->employee->id)
                ->whereDate('attendance_date', $monday->format('Y-m-d'))
                ->where('status', 'sick')
                ->exists()
        );
    }

    public function test_reject_leave_and_employee_cancel_approved_leave_restores_quota(): void
    {
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();
        $sitiUser = User::where('email', 'siti.aminah@company.co.id')->firstOrFail();
        $admin = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();

        $monday = CarbonImmutable::now('Asia/Jakarta')->next('Monday');

        // 1. Reject flow
        Sanctum::actingAs($budiUser);
        $req1 = $this->postJson('/api/v1/leave-requests', [
            'type' => 'permit',
            'start_date' => $monday->format('Y-m-d'),
            'end_date' => $monday->format('Y-m-d'),
            'reason' => 'Izin urusan pribadi',
        ])->assertStatus(201);
        $req1Id = $req1->json('data.id');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/leave-requests/{$req1Id}/reject", [
            'rejection_reason' => 'Beban kerja tim sedang tinggi pada tanggal tersebut.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', 'Beban kerja tim sedang tinggi pada tanggal tersebut.');

        // Approving already rejected request returns 409
        $this->postJson("/api/v1/admin/leave-requests/{$req1Id}/approve")
            ->assertStatus(409);

        // 2. Employee cancels approved future annual leave => restores quota & cleans attendance
        $nextWeek = $monday->addWeek();
        Sanctum::actingAs($budiUser);
        $req2 = $this->postJson('/api/v1/leave-requests', [
            'type' => 'annual_leave',
            'start_date' => $nextWeek->format('Y-m-d'),
            'end_date' => $nextWeek->format('Y-m-d'),
            'reason' => 'Cuti rencana liburan',
        ])->assertStatus(201);
        $req2Id = $req2->json('data.id');

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/admin/leave-requests/{$req2Id}/approve")->assertOk();

        // Anti-IDOR: Siti cannot cancel Budi's leave
        Sanctum::actingAs($sitiUser);
        $this->postJson("/api/v1/leave-requests/{$req2Id}/cancel")->assertStatus(403);

        // Budi cancels before start_date
        Sanctum::actingAs($budiUser);
        $this->postJson("/api/v1/leave-requests/{$req2Id}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $quota = LeaveQuota::where('employee_id', $budiUser->employee->id)
            ->where('year', (int) $nextWeek->format('Y'))
            ->firstOrFail();
        $this->assertEquals(0, $quota->used_days);

        $this->assertDatabaseMissing('attendances', [
            'leave_request_id' => $req2Id,
        ]);
    }
}
