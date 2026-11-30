<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportAndNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_dashboard_summary_and_attendance_reports(): void
    {
        $admin = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();
        $budi = Employee::where('employee_code', 'EMP-2026-001')->firstOrFail();
        $today = CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d');

        Attendance::create([
            'employee_id' => $budi->id,
            'attendance_date' => $today,
            'clock_in_at' => "{$today} 08:05:00",
            'status' => 'present',
            'late_minutes' => 0,
            'work_duration_minutes' => 535,
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.total_active_employees', 3)
            ->assertJsonPath('data.present_count', 1)
            ->assertJsonPath('data.not_clocked_in_count', 2);

        $this->getJson("/api/v1/admin/reports/attendances?start_date={$today}&end_date={$today}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(3, 'data');
    }

    public function test_admin_can_export_xlsx_and_pdf_reports_and_employee_is_forbidden(): void
    {
        $admin = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();

        // Employee forbidden
        Sanctum::actingAs($budiUser);
        $this->get('/api/v1/admin/reports/attendances/export?format=xlsx')->assertStatus(403);
        $this->get('/api/v1/admin/reports/attendances/export?format=pdf')->assertStatus(403);

        Sanctum::actingAs($admin);

        $xlsx = $this->get('/api/v1/admin/reports/attendances/export?format=xlsx&start_date=2026-11-01&end_date=2026-11-30');
        $xlsx->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $xlsx->headers->get('Content-Type')
        );
        $this->assertStringContainsString(
            'laporan-absensi-20261101-20261130.xlsx',
            (string) $xlsx->headers->get('Content-Disposition')
        );

        $pdf = $this->get('/api/v1/admin/reports/attendances/export?format=pdf&start_date=2026-11-01&end_date=2026-11-30');
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));
        $this->assertStringContainsString(
            'laporan-absensi-20261101-20261130.pdf',
            (string) $pdf->headers->get('Content-Disposition')
        );
    }

    public function test_notifications_mark_read_and_idor_protection(): void
    {
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();
        $sitiUser = User::where('email', 'siti.aminah@company.co.id')->firstOrFail();
        $admin = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();

        $monday = CarbonImmutable::now('Asia/Jakarta')->next('Monday');

        // Budi submits leave => Admin gets LeaveRequestSubmitted notification
        Sanctum::actingAs($budiUser);
        $this->postJson('/api/v1/leave-requests', [
            'type' => 'permit',
            'start_date' => $monday->format('Y-m-d'),
            'end_date' => $monday->format('Y-m-d'),
            'reason' => 'Keperluan keluarga',
        ])->assertStatus(201);

        Sanctum::actingAs($admin);
        $notifRes = $this->getJson('/api/v1/notifications')->assertOk();
        $notifRes->assertJsonPath('data.unread_count', 1);
        $notifId = $notifRes->json('data.items.0.id');

        // Anti-IDOR: Siti cannot mark Admin's notification as read
        Sanctum::actingAs($sitiUser);
        $this->patchJson("/api/v1/notifications/{$notifId}/read")->assertStatus(403);

        // Admin marks read
        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/notifications/{$notifId}/read")->assertOk();
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('data.unread_count', 0);

        // Admin marks all read
        $this->postJson('/api/v1/notifications/read-all')->assertOk();
    }
}
