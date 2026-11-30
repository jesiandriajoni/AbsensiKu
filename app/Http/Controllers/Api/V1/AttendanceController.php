<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\ClockActionRequest;
use App\Http\Requests\Attendance\CorrectAttendanceRequest;
use App\Models\Attendance;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly AttendanceService $attendanceService)
    {
    }

    public function today(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;
        if (! $employee) {
            throw new BusinessRuleException('Akun Anda tidak memiliki profil karyawan.', 'FORBIDDEN', 403);
        }

        return response()->json([
            'success' => true,
            'message' => 'Status absensi hari ini berhasil diambil',
            'data' => $this->attendanceService->getTodayStatus($employee),
        ]);
    }

    public function clockIn(ClockActionRequest $request): JsonResponse
    {
        $employee = $request->user()->employee;
        if (! $employee) {
            throw new BusinessRuleException('Akun Anda tidak memiliki profil karyawan.', 'FORBIDDEN', 403);
        }

        $attendance = $this->attendanceService->clockIn(
            $employee,
            $request->file('photo'),
            $request->validated('notes')
        );

        return response()->json([
            'success' => true,
            'message' => 'Clock-In berhasil dicatat',
            'data' => $this->attendanceService->formatAttendance($attendance),
        ], 201);
    }

    public function clockOut(ClockActionRequest $request): JsonResponse
    {
        $employee = $request->user()->employee;
        if (! $employee) {
            throw new BusinessRuleException('Akun Anda tidak memiliki profil karyawan.', 'FORBIDDEN', 403);
        }

        $attendance = $this->attendanceService->clockOut(
            $employee,
            $request->file('photo'),
            $request->validated('notes')
        );

        return response()->json([
            'success' => true,
            'message' => 'Clock-Out berhasil dicatat',
            'data' => $this->attendanceService->formatAttendance($attendance),
        ]);
    }

    public function photo(Attendance $attendance, string $type): StreamedResponse
    {
        if (! in_array($type, ['clock_in', 'clock_out'], true)) {
            abort(404, 'Tipe foto tidak valid.');
        }

        $this->authorize('viewPhoto', $attendance);

        $path = $type === 'clock_in' ? $attendance->clock_in_photo_path : $attendance->clock_out_photo_path;
        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404, 'Foto selfie tidak ditemukan.');
        }

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $user = $request->user();
        $now = CarbonImmutable::now('Asia/Jakarta');

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $startDate = CarbonImmutable::parse($request->query('start_date'), 'Asia/Jakarta')->startOfDay();
            $endDate = CarbonImmutable::parse($request->query('end_date'), 'Asia/Jakarta')->startOfDay();
        } else {
            $month = (int) $request->query('month', $now->month);
            $year = (int) $request->query('year', $now->year);
            $startDate = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'Asia/Jakarta');
            $endDate = $startDate->endOfMonth()->startOfDay();
        }

        $query = Attendance::query()
            ->with(['employee.department:id,code,name', 'employee.position:id,code,name', 'shift:id,code,name'])
            ->whereDate('attendance_date', '>=', $startDate->format('Y-m-d'))
            ->whereDate('attendance_date', '<=', $endDate->format('Y-m-d'))
            ->orderByDesc('attendance_date');

        if (! $user->isAdminHrd()) {
            if (! $user->employee) {
                throw new BusinessRuleException('Profil karyawan tidak ditemukan.', 'FORBIDDEN', 403);
            }
            $query->where('employee_id', $user->employee->id);
        } else {
            if ($employeeId = $request->query('employee_id')) {
                $query->where('employee_id', (int) $employeeId);
            }
            if ($departmentId = $request->query('department_id')) {
                $query->whereHas('employee', fn ($q) => $q->where('department_id', (int) $departmentId));
            }
            if ($status = $request->query('status')) {
                $query->where('status', $status);
            }
        }

        $records = $query->get();

        $summary = [
            'present' => $records->where('status', 'present')->count(),
            'late' => $records->where('status', 'late')->count(),
            'leave' => $records->where('status', 'leave')->count(),
            'sick' => $records->where('status', 'sick')->count(),
            'permit' => $records->where('status', 'permit')->count(),
            'absent' => $records->where('status', 'absent')->count(),
        ];

        $items = $records->map(function (Attendance $att) {
            $data = $this->attendanceService->formatAttendance($att);
            $data['employee'] = $att->employee?->only(['id', 'employee_code', 'full_name']);
            $data['department'] = $att->employee?->department?->only(['id', 'name']);
            $data['shift'] = $att->shift?->only(['id', 'code', 'name']);

            return $data;
        });

        return response()->json([
            'success' => true,
            'message' => 'Riwayat absensi berhasil diambil',
            'data' => [
                'records' => $items,
                'summary' => $summary,
            ],
        ]);
    }

    public function correct(CorrectAttendanceRequest $request, Attendance $attendance): JsonResponse
    {
        $updated = $this->attendanceService->correctAttendance(
            $attendance,
            $request->validated(),
            $request->user()->id
        );

        return response()->json([
            'success' => true,
            'message' => 'Data absensi berhasil dikoreksi',
            'data' => $this->attendanceService->formatAttendance($updated),
        ]);
    }

    public function audits(Attendance $attendance): JsonResponse
    {
        $audits = $attendance->audits()
            ->with('actor:id,name,email')
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Riwayat audit absensi berhasil diambil',
            'data' => $audits,
        ]);
    }
}
