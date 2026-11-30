<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\StoreEmployeeRequest;
use App\Http\Requests\Master\UpdateEmployeeRequest;
use App\Http\Requests\Master\UpdateEmployeeStatusRequest;
use App\Models\Employee;
use App\Models\LeaveQuota;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Employee::query()
            ->with(['user:id,role,is_active', 'department:id,code,name', 'position:id,code,name'])
            ->orderBy('full_name');

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($departmentId = $request->query('department_id')) {
            $query->where('department_id', (int) $departmentId);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 15)));
        $paginator = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Daftar karyawan berhasil diambil',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreEmployeeRequest $request): JsonResponse
    {
        $data = $request->validated();

        $employee = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['full_name'],
                'email' => $data['email'],
                'username' => $data['employee_code'],
                'password' => $data['initial_password'],
                'role' => $data['role'],
                'is_active' => true,
            ]);

            $employee = Employee::create([
                'user_id' => $user->id,
                'department_id' => $data['department_id'],
                'position_id' => $data['position_id'],
                'employee_code' => $data['employee_code'],
                'full_name' => $data['full_name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'join_date' => $data['join_date'],
                'status' => 'active',
            ]);

            LeaveQuota::create([
                'employee_id' => $employee->id,
                'year' => (int) now('Asia/Jakarta')->format('Y'),
                'total_days' => $data['annual_leave_quota'] ?? 12,
                'used_days' => 0,
            ]);

            return $employee->load(['user:id,role,is_active', 'department:id,code,name', 'position:id,code,name']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Karyawan berhasil ditambahkan',
            'data' => $employee,
        ], 201);
    }

    public function update(UpdateEmployeeRequest $request, Employee $employee): JsonResponse
    {
        $data = $request->validated();

        $updated = DB::transaction(function () use ($employee, $data) {
            $employee->update([
                'employee_code' => $data['employee_code'],
                'full_name' => $data['full_name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'department_id' => $data['department_id'],
                'position_id' => $data['position_id'],
                'join_date' => $data['join_date'],
            ]);

            $userPayload = [
                'name' => $data['full_name'],
                'email' => $data['email'],
                'username' => $data['employee_code'],
            ];
            if (isset($data['role'])) {
                $userPayload['role'] = $data['role'];
            }
            $employee->user()->update($userPayload);

            if (isset($data['annual_leave_quota'])) {
                $year = (int) now('Asia/Jakarta')->format('Y');
                $quota = LeaveQuota::query()->firstOrCreate(
                    ['employee_id' => $employee->id, 'year' => $year],
                    ['total_days' => $data['annual_leave_quota'], 'used_days' => 0]
                );
                if ($quota->used_days <= $data['annual_leave_quota']) {
                    $quota->total_days = $data['annual_leave_quota'];
                    $quota->save();
                }
            }

            return $employee->fresh(['user:id,role,is_active', 'department:id,code,name', 'position:id,code,name']);
        });

        return response()->json([
            'success' => true,
            'message' => 'Profil karyawan berhasil diperbarui',
            'data' => $updated,
        ]);
    }

    public function updateStatus(UpdateEmployeeStatusRequest $request, Employee $employee): JsonResponse
    {
        $newStatus = $request->validated('status');

        DB::transaction(function () use ($employee, $newStatus) {
            $employee->status = $newStatus;
            $employee->save();

            $isActive = $newStatus === 'active';
            $employee->user()->update(['is_active' => $isActive]);

            if (! $isActive) {
                DB::table('sessions')->where('user_id', $employee->user_id)->delete();
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Status karyawan diperbarui',
            'data' => [
                'id' => $employee->id,
                'status' => $employee->status,
            ],
        ]);
    }
}
