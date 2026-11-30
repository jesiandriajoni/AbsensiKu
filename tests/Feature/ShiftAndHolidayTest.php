<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShiftAndHolidayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_shift_crud_overnight_detection_and_delete_protection(): void
    {
        $admin = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();
        Sanctum::actingAs($admin);

        // Create overnight shift
        $create = $this->postJson('/api/v1/shifts', [
            'name' => 'Shift Lembur Malam',
            'code' => 'LBR-MLM',
            'clock_in_time' => '21:00:00',
            'clock_out_time' => '05:00:00',
            'late_tolerance_minutes' => 10,
            'work_days' => [1, 2, 3, 4, 5],
            'allow_holiday_work' => false,
        ]);

        $create->assertStatus(201)
            ->assertJsonPath('data.is_overnight', true);
        $shiftId = $create->json('data.id');

        // Delete unused shift succeeds
        $this->deleteJson("/api/v1/shifts/{$shiftId}")->assertOk();

        // Delete active shift in use returns 409 Conflict
        $pagi = Shift::where('code', 'PAGI')->firstOrFail();
        $this->deleteJson("/api/v1/shifts/{$pagi->id}")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'RESOURCE_IN_USE');
    }

    public function test_shift_assignment_and_overlap_prevention(): void
    {
        $admin = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();
        $budi = Employee::where('employee_code', 'EMP-2026-001')->firstOrFail();
        $malam = Shift::where('code', 'MALAM')->firstOrFail();

        Sanctum::actingAs($admin);

        // Budi already has an open-ended assignment from 2026-01-01 (from DatabaseSeeder)
        // Assigning overlapping schedule should return 422 SCHEDULE_OVERLAP
        $this->postJson('/api/v1/shift-assignments', [
            'shift_id' => $malam->id,
            'employee_ids' => [$budi->id],
            'effective_from' => '2026-12-01',
            'effective_to' => null,
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'SCHEDULE_OVERLAP');

        // Assigning non-overlapping schedule in 2025 should succeed
        $this->postJson('/api/v1/shift-assignments', [
            'shift_id' => $malam->id,
            'employee_ids' => [$budi->id],
            'effective_from' => '2025-01-01',
            'effective_to' => '2025-12-31',
        ])->assertStatus(201)
            ->assertJsonPath('success', true);
    }

    public function test_holiday_crud_and_rbac(): void
    {
        $admin = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();

        // Employee forbidden
        Sanctum::actingAs($budiUser);
        $this->getJson('/api/v1/holidays')->assertStatus(403);
        $this->postJson('/api/v1/holidays', [
            'date' => '2026-05-01',
            'name' => 'Hari Buruh',
        ])->assertStatus(403);

        // Admin CRUD
        Sanctum::actingAs($admin);
        $create = $this->postJson('/api/v1/holidays', [
            'date' => '2026-05-01',
            'name' => 'Hari Buruh Internasional',
            'is_national_holiday' => true,
        ]);
        $create->assertStatus(201);
        $holidayId = $create->json('data.id');

        $this->getJson('/api/v1/holidays?year=2026')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Hari Buruh Internasional']);

        $this->deleteJson("/api/v1/holidays/{$holidayId}")->assertOk();
    }
}
