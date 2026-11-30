<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Models\User;
use App\Services\ShiftService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function __construct(private readonly ShiftService $shiftService)
    {
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $identifier = trim($request->validated('identifier'));
        $password = $request->validated('password');

        $user = User::query()
            ->with('employee')
            ->where(function ($query) use ($identifier) {
                $query->where('email', $identifier)
                    ->orWhere('username', $identifier);
            })
            ->first();

        $isEmployeeActive = $user?->employee ? $user->employee->status === 'active' : ($user?->role === 'admin_hrd');

        if (! $user || ! $user->is_active || ! $isEmployeeActive || ! Hash::check($password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Kredensial tidak valid atau akun Anda tidak aktif.',
                'error_code' => 'INVALID_CREDENTIALS',
            ], 401);
        }

        Auth::guard('web')->login($user);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $user->forceFill([
            'last_login_at' => CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s'),
        ])->save();

        $redirectTo = $user->isAdminHrd() ? '/admin/dashboard' : '/employee/dashboard';

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'employee_id' => $user->employee?->id,
                ],
                'redirect_to' => $redirectTo,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil',
            'data' => null,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['employee.department', 'employee.position']);
        $activeShift = $user->employee
            ? $this->shiftService->resolveShiftForDate($user->employee, CarbonImmutable::now('Asia/Jakarta'))
            : null;

        return response()->json([
            'success' => true,
            'message' => 'Data profil berhasil diambil',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'username' => $user->username,
                'role' => $user->role,
                'is_active' => $user->is_active,
                'employee' => $user->employee ? [
                    'id' => $user->employee->id,
                    'employee_code' => $user->employee->employee_code,
                    'full_name' => $user->employee->full_name,
                    'email' => $user->employee->email,
                    'phone' => $user->employee->phone,
                    'join_date' => $user->employee->join_date?->format('Y-m-d'),
                    'status' => $user->employee->status,
                    'department' => $user->employee->department?->only(['id', 'code', 'name']),
                    'position' => $user->employee->position?->only(['id', 'code', 'name']),
                    'active_shift' => $activeShift?->only(['id', 'code', 'name', 'clock_in_time', 'clock_out_time', 'late_tolerance_minutes']),
                ] : null,
            ],
        ]);
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->validated('current_password'), $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Kata sandi saat ini tidak sesuai.',
                'error_code' => 'VALIDATION_ERROR',
                'errors' => ['current_password' => ['Kata sandi saat ini salah.']],
            ], 422);
        }

        $user->password = $request->validated('password');
        $user->save();

        if ($request->hasSession()) {
            $currentSessionId = $request->session()->getId();
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->where('id', '!=', $currentSessionId)
                ->delete();

            $request->session()->regenerate();
        }

        return response()->json([
            'success' => true,
            'message' => 'Kata sandi berhasil diperbarui',
            'data' => null,
        ]);
    }
}
