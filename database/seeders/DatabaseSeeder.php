<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveQuota;
use App\Models\Position;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $year = (int) now('Asia/Jakarta')->format('Y');

        // 1. Departments
        $hrdDept = Department::updateOrCreate(['code' => 'HRD'], [
            'name' => 'Human Resources & GA',
            'description' => 'Pengelolaan SDM, absensi, dan administrasi kantor',
            'is_active' => true,
        ]);
        $engDept = Department::updateOrCreate(['code' => 'ENG'], [
            'name' => 'Engineering',
            'description' => 'Pengembangan produk dan infrastruktur teknologi',
            'is_active' => true,
        ]);
        $opsDept = Department::updateOrCreate(['code' => 'OPS'], [
            'name' => 'Operations',
            'description' => 'Operasional harian dan dukungan pelanggan',
            'is_active' => true,
        ]);

        // 2. Positions
        $hrManagerPos = Position::updateOrCreate(['code' => 'HR-MGR'], [
            'name' => 'HRD Manager',
            'description' => 'Manajer Sumber Daya Manusia',
            'is_active' => true,
        ]);
        $beDevPos = Position::updateOrCreate(['code' => 'BE-DEV'], [
            'name' => 'Backend Developer',
            'description' => 'Pengembang layanan backend & API',
            'is_active' => true,
        ]);
        $opsStaffPos = Position::updateOrCreate(['code' => 'OPS-STF'], [
            'name' => 'Operations Staff',
            'description' => 'Staf operasional harian',
            'is_active' => true,
        ]);

        // 3. Shifts
        $shiftPagi = Shift::updateOrCreate(['code' => 'PAGI'], [
            'name' => 'Shift Pagi Reguler',
            'clock_in_time' => '08:00:00',
            'clock_out_time' => '17:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
            'work_days' => [1, 2, 3, 4, 5],
            'allow_holiday_work' => false,
            'is_active' => true,
        ]);

        $shiftMalam = Shift::updateOrCreate(['code' => 'MALAM'], [
            'name' => 'Shift Malam Operasional',
            'clock_in_time' => '22:00:00',
            'clock_out_time' => '06:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => true,
            'work_days' => [1, 2, 3, 4, 5, 6],
            'allow_holiday_work' => true,
            'is_active' => true,
        ]);

        // 4. Demo Users & Employees
        $adminUser = User::updateOrCreate(['email' => 'admin.hrd@company.co.id'], [
            'name' => 'Rina Kusuma (Admin HRD)',
            'username' => 'HRD-2026-001',
            'password' => 'Password123!',
            'role' => 'admin_hrd',
            'is_active' => true,
        ]);

        $adminEmp = Employee::updateOrCreate(['employee_code' => 'HRD-2026-001'], [
            'user_id' => $adminUser->id,
            'department_id' => $hrdDept->id,
            'position_id' => $hrManagerPos->id,
            'full_name' => 'Rina Kusuma',
            'email' => 'admin.hrd@company.co.id',
            'phone' => '081234567890',
            'join_date' => '2024-01-10',
            'status' => 'active',
        ]);

        $emp1User = User::updateOrCreate(['email' => 'budi.santoso@company.co.id'], [
            'name' => 'Budi Santoso',
            'username' => 'EMP-2026-001',
            'password' => 'Password123!',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $emp1 = Employee::updateOrCreate(['employee_code' => 'EMP-2026-001'], [
            'user_id' => $emp1User->id,
            'department_id' => $engDept->id,
            'position_id' => $beDevPos->id,
            'full_name' => 'Budi Santoso',
            'email' => 'budi.santoso@company.co.id',
            'phone' => '081298765432',
            'join_date' => '2025-03-01',
            'status' => 'active',
        ]);

        $emp2User = User::updateOrCreate(['email' => 'siti.aminah@company.co.id'], [
            'name' => 'Siti Aminah',
            'username' => 'EMP-2026-002',
            'password' => 'Password123!',
            'role' => 'employee',
            'is_active' => true,
        ]);

        $emp2 = Employee::updateOrCreate(['employee_code' => 'EMP-2026-002'], [
            'user_id' => $emp2User->id,
            'department_id' => $opsDept->id,
            'position_id' => $opsStaffPos->id,
            'full_name' => 'Siti Aminah',
            'email' => 'siti.aminah@company.co.id',
            'phone' => '081311223344',
            'join_date' => '2025-06-15',
            'status' => 'active',
        ]);

        // 5. Shift Assignments
        foreach ([$adminEmp, $emp1, $emp2] as $emp) {
            ShiftAssignment::firstOrCreate(
                ['employee_id' => $emp->id, 'effective_from' => '2026-01-01'],
                [
                    'shift_id' => $emp->id === $emp2->id ? $shiftMalam->id : $shiftPagi->id,
                    'effective_to' => null,
                    'assigned_by' => $adminUser->id,
                    'notes' => 'Jadwal shift awal tahun berjalan',
                ]
            );

            // 6. Leave Quotas
            LeaveQuota::firstOrCreate(
                ['employee_id' => $emp->id, 'year' => $year],
                ['total_days' => 12, 'used_days' => 0]
            );
        }

        // 7. National Holidays
        $holidays = [
            ['date' => "{$year}-01-01", 'name' => 'Tahun Baru Masehi', 'is_national_holiday' => true],
            ['date' => "{$year}-08-17", 'name' => 'Hari Kemerdekaan Republik Indonesia', 'is_national_holiday' => true],
            ['date' => "{$year}-12-25", 'name' => 'Hari Raya Natal', 'is_national_holiday' => true],
        ];

        foreach ($holidays as $h) {
            Holiday::updateOrCreate(['date' => $h['date']], [
                'name' => $h['name'],
                'is_national_holiday' => $h['is_national_holiday'],
                'created_by' => $adminUser->id,
            ]);
        }
    }
}
