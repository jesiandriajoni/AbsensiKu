<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_login_succeeds_with_email_and_username_for_active_users(): void
    {
        $adminLogin = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'admin.hrd@company.co.id',
            'password' => 'Password123!',
        ]);

        $adminLogin->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'admin_hrd')
            ->assertJsonPath('data.redirect_to', '/admin/dashboard');

        $nipLogin = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'EMP-2026-001',
            'password' => 'Password123!',
        ]);

        $nipLogin->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'employee')
            ->assertJsonPath('data.redirect_to', '/employee/dashboard');
    }

    public function test_login_rejects_invalid_password_inactive_user_and_inactive_employee(): void
    {
        // Wrong password
        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'budi.santoso@company.co.id',
            'password' => 'WrongPassword123!',
        ])->assertStatus(401)->assertJsonPath('error_code', 'INVALID_CREDENTIALS');

        // Inactive user
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();
        $budiUser->update(['is_active' => false]);

        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'budi.santoso@company.co.id',
            'password' => 'Password123!',
        ])->assertStatus(401)->assertJsonPath('error_code', 'INVALID_CREDENTIALS');

        // Active user but inactive employee
        $budiUser->update(['is_active' => true]);
        Employee::where('user_id', $budiUser->id)->update(['status' => 'inactive']);

        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'budi.santoso@company.co.id',
            'password' => 'Password123!',
        ])->assertStatus(401)->assertJsonPath('error_code', 'INVALID_CREDENTIALS');
    }

    public function test_me_and_logout_endpoints(): void
    {
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();

        $this->actingAs($budiUser, 'web')
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email', 'budi.santoso@company.co.id')
            ->assertJsonPath('data.employee.employee_code', 'EMP-2026-001')
            ->assertJsonPath('data.employee.department.code', 'ENG')
            ->assertJsonPath('data.employee.position.code', 'BE-DEV');

        $this->actingAs($budiUser, 'web')
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_update_password_validates_current_password_and_updates_hash(): void
    {
        $budiUser = User::where('email', 'budi.santoso@company.co.id')->firstOrFail();

        Sanctum::actingAs($budiUser);

        // Wrong current password
        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'WrongOldPass1',
            'password' => 'NewSecret123!',
            'password_confirmation' => 'NewSecret123!',
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'VALIDATION_ERROR');

        // Valid password change
        $this->putJson('/api/v1/auth/password', [
            'current_password' => 'Password123!',
            'password' => 'NewSecret123!',
            'password_confirmation' => 'NewSecret123!',
        ])->assertOk()
            ->assertJsonPath('success', true);

        $budiUser->refresh();
        $this->assertTrue(Hash::check('NewSecret123!', $budiUser->password));
        $this->assertFalse(Hash::check('Password123!', $budiUser->password));
    }
}
