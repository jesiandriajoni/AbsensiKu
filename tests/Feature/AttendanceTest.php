<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceAudit;
use App\Models\Employee;
use App\Models\LeaveQuota;
use App\Models\User;
use App\Services\ReportExportService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_home_redirects_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_login_success_and_generic_error_on_invalid_or_inactive(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'budi.santoso@company.co.id',
            'password' => 'Password123!',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'employee')
            ->assertJsonPath('data.redirect_to', '/employee/dashboard');

        $bad = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'unknown@company.co.id',
            'password' => 'WrongPassword123',
        ]);

        $bad->assertStatus(401)
            ->assertJsonPath('error_code', 'INVALID_CREDENTIALS');
    }

    public function test_employee_cannot_access_admin_endpoints(): void
    {
        $employeeUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();

        $this->actingAs($employeeUser, 'web')
            ->getJson('/api/v1/employees')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'FORBIDDEN');

        $this->actingAs($employeeUser, 'web')
            ->getJson('/api/v1/admin/dashboard/summary')
            ->assertStatus(403);
    }

    public function test_clock_in_clock_out_and_idor_protection_on_photo(): void
    {
        Storage::fake('local');

        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();
        $sitiUser = User::where('email', 'siti.aminah@company.co.id')->firstOrFail();

        $selfieIn = UploadedFile::fake()->image('selfie_in.jpg', 640, 480);
        $selfieOut = UploadedFile::fake()->image('selfie_out.jpg', 640, 480);

        $clockIn = $this->actingAs($budiUser, 'web')
            ->post('/api/v1/attendances/clock-in', [
                'photo' => $selfieIn,
                'notes' => 'WFO',
            ], ['Accept' => 'application/json']);

        $clockIn->assertStatus(201)->assertJsonPath('success', true);
        $attendanceId = $clockIn->json('data.id');

        $this->actingAs($budiUser, 'web')
            ->post('/api/v1/attendances/clock-in', [
                'photo' => UploadedFile::fake()->image('selfie2.jpg', 640, 480),
            ], ['Accept' => 'application/json'])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'ALREADY_CLOCKED_IN');

        Sanctum::actingAs($sitiUser);
        $this->get("/api/v1/attendances/{$attendanceId}/photo/clock_in")
            ->assertStatus(403);

        Sanctum::actingAs($budiUser);
        $photoRes = $this->get("/api/v1/attendances/{$attendanceId}/photo/clock_in");
        $photoRes->assertOk();
        $this->assertEquals('nosniff', $photoRes->headers->get('X-Content-Type-Options'));

        $this->post('/api/v1/attendances/clock-out', [
            'photo' => $selfieOut,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_leave_submit_approve_and_revoke_with_quota_rollback(): void
    {
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();
        $adminUser = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();

        $monday = now('Asia/Jakarta')->next('Monday');
        $tuesday = $monday->copy()->addDay();

        $submit = $this->actingAs($budiUser, 'web')
            ->postJson('/api/v1/leave-requests', [
                'type' => 'annual_leave',
                'start_date' => $monday->format('Y-m-d'),
                'end_date' => $tuesday->format('Y-m-d'),
                'reason' => 'Keperluan keluarga mendadak',
            ]);

        $submit->assertStatus(201)->assertJsonPath('data.effective_days', 2);
        $leaveId = $submit->json('data.id');

        Sanctum::actingAs($adminUser);
        $this->postJson("/api/v1/admin/leave-requests/{$leaveId}/approve", ['approval_notes' => 'OK'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $quota = LeaveQuota::where('employee_id', $budiUser->employee->id)
            ->where('year', (int) $monday->format('Y'))
            ->firstOrFail();
        $this->assertEquals(2, $quota->used_days);

        $this->postJson("/api/v1/admin/leave-requests/{$leaveId}/revoke", ['reason' => 'Dibatalkan oleh karyawan'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $quota->refresh();
        $this->assertEquals(0, $quota->used_days);
    }

    public function test_attendance_audit_is_immutable(): void
    {
        $budi = Employee::where('employee_code', 'EMP-2026-001')->firstOrFail();
        $adminUser = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();

        $attendance = Attendance::create([
            'employee_id' => $budi->id,
            'attendance_date' => '2026-11-30',
            'status' => 'absent',
        ]);

        $this->actingAs($adminUser, 'web')
            ->putJson("/api/v1/attendances/{$attendance->id}/correct", [
                'clock_in_at' => '2026-11-30 08:00:00',
                'clock_out_at' => '2026-11-30 17:00:00',
                'status' => 'present',
                'reason' => 'Kendala jaringan saat absen pagi hari',
            ])
            ->assertOk();

        $audit = AttendanceAudit::firstOrFail();

        $this->expectException(RuntimeException::class);
        $audit->update(['reason' => 'Tampered']);
    }

    public function test_spreadsheet_formula_injection_sanitization(): void
    {
        $this->assertSame("'=SUM(1+1)", ReportExportService::sanitizeSpreadsheetCell('=SUM(1+1)'));
        $this->assertSame("'+1+1", ReportExportService::sanitizeSpreadsheetCell('+1+1'));
        $this->assertSame("'-1+1", ReportExportService::sanitizeSpreadsheetCell('-1+1'));
        $this->assertSame("'@SUM(A1)", ReportExportService::sanitizeSpreadsheetCell('@SUM(A1)'));
        $this->assertSame('Budi Santoso', ReportExportService::sanitizeSpreadsheetCell('Budi Santoso'));
    }
}
