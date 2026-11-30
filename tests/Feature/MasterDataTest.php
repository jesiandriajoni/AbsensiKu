<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveQuota;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_department_crud_and_delete_protection(): void
    {
        $admin = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();
        Sanctum::actingAs($admin);

        // Create
        $create = $this->postJson('/api/v1/departments', [
            'name' => 'Finance & Accounting',
            'code' => 'FIN',
            'description' => 'Keuangan perusahaan',
        ]);
        $create->assertStatus(201)->assertJsonPath('data.code', 'FIN');
        $deptId = $create->json('data.id');

        // Update
        $this->putJson("/api/v1/departments/{$deptId}", [
            'name' => 'Finance & Tax',
            'code' => 'FIN',
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.name', 'Finance & Tax');

        // Delete unused department succeeds
        $this->deleteJson("/api/v1/departments/{$deptId}")
            ->assertOk()
            ->assertJsonPath('success', true);

        // Delete department with active employees returns 409 Conflict
        $engDept = Department::where('code', 'ENG')->firstOrFail();
        $this->deleteJson("/api/v1/departments/{$engDept->id}")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'RESOURCE_IN_USE');
    }

    public function test_position_crud_and_delete_protection(): void
    {
        $admin = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();
        Sanctum::actingAs($admin);

        // Create
        $create = $this->postJson('/api/v1/positions', [
            'name' => 'QA Engineer',
            'code' => 'QA-ENG',
        ]);
        $create->assertStatus(201)->assertJsonPath('data.code', 'QA-ENG');
        $posId = $create->json('data.id');

        // Update
        $this->putJson("/api/v1/positions/{$posId}", [
            'name' => 'Lead QA Engineer',
            'code' => 'QA-ENG',
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.name', 'Lead QA Engineer');

        // Delete unused position succeeds
        $this->deleteJson("/api/v1/positions/{$posId}")->assertOk();

        // Delete position referenced by employees returns 409 Conflict
        $bePos = Position::where('code', 'BE-DEV')->firstOrFail();
        $this->deleteJson("/api/v1/positions/{$bePos->id}")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'RESOURCE_IN_USE');
    }

    public function test_employee_create_update_and_deactivate_preserves_history(): void
    {
        $admin = User::where('email', 'admin.hrd@company.co.id')->firstOrFail();
        $engDept = Department::where('code', 'ENG')->firstOrFail();
        $bePos = Position::where('code', 'BE-DEV')->firstOrFail();

        Sanctum::actingAs($admin);

        // Create employee
        $create = $this->postJson('/api/v1/employees', [
            'employee_code' => 'EMP-2026-099',
            'full_name' => 'Andi Wijaya',
            'email' => 'andi.wijaya@company.co.id',
            'department_id' => $engDept->id,
            'position_id' => $bePos->id,
            'role' => 'employee',
            'join_date' => '2026-02-01',
            'initial_password' => 'TempPass123!',
            'annual_leave_quota' => 14,
        ]);

        $create->assertStatus(201)
            ->assertJsonPath('data.employee_code', 'EMP-2026-099');

        $empId = $create->json('data.id');

        // Duplicate NIP/Email rejected
        $this->postJson('/api/v1/employees', [
            'employee_code' => 'EMP-2026-099',
            'full_name' => 'Duplicate',
            'email' => 'andi.wijaya@company.co.id',
            'department_id' => $engDept->id,
            'position_id' => $bePos->id,
            'role' => 'employee',
            'join_date' => '2026-02-01',
            'initial_password' => 'TempPass123!',
        ])->assertStatus(422);

        // Quota created with 14 days
        $quota = LeaveQuota::where('employee_id', $empId)->firstOrFail();
        $this->assertEquals(14, $quota->total_days);

        // Create historical attendance record
        Attendance::create([
            'employee_id' => $empId,
            'attendance_date' => '2026-10-01',
            'status' => 'present',
        ]);

        // Deactivate employee
        $this->patchJson("/api/v1/employees/{$empId}/status", [
            'status' => 'inactive',
        ])->assertOk()->assertJsonPath('data.status', 'inactive');

        $employee = Employee::findOrFail($empId);
        $this->assertFalse((bool) $employee->user->is_active);
        $this->assertTrue(
            Attendance::where('employee_id', $empId)
                ->whereDate('attendance_date', '2026-10-01')
                ->exists()
        );

        // Deactivated employee cannot login
        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'andi.wijaya@company.co.id',
            'password' => 'TempPass123!',
        ])->assertStatus(401)->assertJsonPath('error_code', 'INVALID_CREDENTIALS');
    }

    public function test_employee_cannot_access_master_data_endpoints(): void
    {
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();
        Sanctum::actingAs($budiUser);

        $this->getJson('/api/v1/departments')->assertStatus(403)->assertJsonPath('error_code', 'FORBIDDEN');
        $this->postJson('/api/v1/departments', ['name' => 'X', 'code' => 'X'])->assertStatus(403);
        $this->getJson('/api/v1/positions')->assertStatus(403);
        $this->getJson('/api/v1/employees')->assertStatus(403);
    }
}
