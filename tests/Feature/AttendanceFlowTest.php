<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_clock_in_on_time_and_clock_out_normal(): void
    {
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();
        Sanctum::actingAs($budiUser);

        // Monday 2026-11-30 08:10:00 (within 15m tolerance of 08:00:00)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 08:10:00', 'Asia/Jakarta'));

        $this->getJson('/api/v1/attendances/today')
            ->assertOk()
            ->assertJsonPath('data.can_clock_in', true)
            ->assertJsonPath('data.can_clock_out', false);

        $clockIn = $this->post('/api/v1/attendances/clock-in', [
            'photo' => UploadedFile::fake()->image('in.jpg', 640, 480),
            'notes' => 'Masuk tepat waktu',
        ], ['Accept' => 'application/json']);

        $clockIn->assertStatus(201)
            ->assertJsonPath('data.status', 'present')
            ->assertJsonPath('data.late_minutes', 0);

        // Clock out at 17:05:00 (after 17:00:00)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 17:05:00', 'Asia/Jakarta'));

        $clockOut = $this->post('/api/v1/attendances/clock-out', [
            'photo' => UploadedFile::fake()->image('out.jpg', 640, 480),
            'notes' => 'Pulang normal',
        ], ['Accept' => 'application/json']);

        $clockOut->assertOk()
            ->assertJsonPath('data.is_early_leave', false)
            ->assertJsonPath('data.early_leave_minutes', 0)
            ->assertJsonPath('data.work_duration_minutes', 535);

        // Double clock-out rejected with 409
        $this->post('/api/v1/attendances/clock-out', [
            'photo' => UploadedFile::fake()->image('out2.jpg', 640, 480),
        ], ['Accept' => 'application/json'])->assertStatus(409)
            ->assertJsonPath('error_code', 'ALREADY_CLOCKED_OUT');
    }

    public function test_clock_in_late_and_early_leave(): void
    {
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();
        Sanctum::actingAs($budiUser);

        // Monday 2026-11-30 08:30:00 (30m after 08:00:00, past 15m tolerance)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 08:30:00', 'Asia/Jakarta'));

        $clockIn = $this->post('/api/v1/attendances/clock-in', [
            'photo' => UploadedFile::fake()->image('in.jpg', 640, 480),
        ], ['Accept' => 'application/json']);

        $clockIn->assertStatus(201)
            ->assertJsonPath('data.status', 'late')
            ->assertJsonPath('data.late_minutes', 30);

        // Early leave at 16:00:00 (60m before 17:00:00)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 16:00:00', 'Asia/Jakarta'));

        $clockOut = $this->post('/api/v1/attendances/clock-out', [
            'photo' => UploadedFile::fake()->image('out.jpg', 640, 480),
        ], ['Accept' => 'application/json']);

        $clockOut->assertOk()
            ->assertJsonPath('data.is_early_leave', true)
            ->assertJsonPath('data.early_leave_minutes', 60);
    }

    public function test_clock_out_without_clock_in_and_invalid_selfie_rejected(): void
    {
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();
        Sanctum::actingAs($budiUser);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 17:00:00', 'Asia/Jakarta'));

        // Clock-out without clock-in
        $this->post('/api/v1/attendances/clock-out', [
            'photo' => UploadedFile::fake()->image('out.jpg', 640, 480),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'NOT_CLOCKED_IN');

        // Too small selfie dimension (< 320x240)
        $this->post('/api/v1/attendances/clock-in', [
            'photo' => UploadedFile::fake()->image('tiny.jpg', 100, 100),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR');
    }

    public function test_clock_in_rejected_on_holiday_or_approved_leave(): void
    {
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();
        $budi = Employee::where('user_id', $budiUser->id)->firstOrFail();
        $admin = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();

        Sanctum::actingAs($budiUser);

        // On holiday 2026-12-25 (from seeder)
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-25 08:00:00', 'Asia/Jakarta'));
        $this->post('/api/v1/attendances/clock-in', [
            'photo' => UploadedFile::fake()->image('in.jpg', 640, 480),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'NO_ACTIVE_SHIFT');

        // On approved leave
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 08:00:00', 'Asia/Jakarta'));
        LeaveRequest::create([
            'employee_id' => $budi->id,
            'type' => 'annual_leave',
            'start_date' => '2026-11-30',
            'end_date' => '2026-11-30',
            'effective_days' => 1,
            'reason' => 'Cuti pribadi',
            'status' => 'approved',
            'approved_by' => $admin->id,
        ]);

        $this->post('/api/v1/attendances/clock-in', [
            'photo' => UploadedFile::fake()->image('in.jpg', 640, 480),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'ON_APPROVED_LEAVE');
    }

    public function test_admin_correction_recalculates_creates_audit_and_notifies_employee(): void
    {
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();
        $budi = Employee::where('user_id', $budiUser->id)->firstOrFail();
        $admin = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();

        $attendance = Attendance::create([
            'employee_id' => $budi->id,
            'attendance_date' => '2026-11-30',
            'clock_in_at' => '2026-11-30 08:30:00',
            'status' => 'late',
            'late_minutes' => 30,
        ]);

        // Employee cannot correct attendance
        Sanctum::actingAs($budiUser);
        $this->putJson("/api/v1/attendances/{$attendance->id}/correct", [
            'clock_in_at' => '2026-11-30 08:00:00',
            'clock_out_at' => '2026-11-30 17:00:00',
            'status' => 'present',
            'reason' => 'Attempt self correction',
        ])->assertStatus(403);

        // Admin correction with invalid time order rejected
        Sanctum::actingAs($admin);
        $this->putJson("/api/v1/attendances/{$attendance->id}/correct", [
            'clock_in_at' => '2026-11-30 17:00:00',
            'clock_out_at' => '2026-11-30 08:00:00',
            'status' => 'present',
            'reason' => 'Invalid clock out before clock in',
        ])->assertStatus(422);

        // Valid admin correction
        $this->putJson("/api/v1/attendances/{$attendance->id}/correct", [
            'clock_in_at' => '2026-11-30 08:00:00',
            'clock_out_at' => '2026-11-30 17:00:00',
            'status' => 'present',
            'reason' => 'Koreksi karena kendala jaringan kantor pagi ini',
        ])->assertOk()
            ->assertJsonPath('data.status', 'present')
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.work_duration_minutes', 540)
            ->assertJsonPath('data.is_corrected', true);

        // Audit trail recorded
        $this->getJson("/api/v1/attendances/{$attendance->id}/audits")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.actor_id', $admin->id);

        // Employee received in-app notification
        Sanctum::actingAs($budiUser);
        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonPath('data.items.0.type', 'AttendanceCorrected');

        // Employee history includes record
        $this->getJson('/api/v1/attendances/history?month=11&year=2026')
            ->assertOk()
            ->assertJsonPath('data.summary.present', 1);
    }
}
