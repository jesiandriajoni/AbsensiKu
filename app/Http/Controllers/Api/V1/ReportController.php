<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\ReportExportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ReportController extends Controller
{
    public function __construct(private readonly ReportExportService $reportService)
    {
    }

    public function dashboardSummary(): JsonResponse
    {
        $today = CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d');

        $totalActiveEmployees = Employee::query()->where('status', 'active')->count();
        $todayAttendances = Attendance::query()->whereDate('attendance_date', $today)->get();

        $presentCount = $todayAttendances->where('status', 'present')->count();
        $lateCount = $todayAttendances->where('status', 'late')->count();
        $onLeaveCount = $todayAttendances->whereIn('status', ['leave', 'sick', 'permit'])->count();
        $clockedOrLeaveEmployeeIds = $todayAttendances->pluck('employee_id')->all();

        $notClockedInCount = Employee::query()
            ->where('status', 'active')
            ->whereNotIn('id', $clockedOrLeaveEmployeeIds)
            ->count();

        $pendingLeaveRequestsCount = LeaveRequest::query()->where('status', 'pending')->count();

        return response()->json([
            'success' => true,
            'message' => 'Ringkasan dashboard berhasil diambil',
            'data' => [
                'date' => $today,
                'total_active_employees' => $totalActiveEmployees,
                'present_count' => $presentCount,
                'late_count' => $lateCount,
                'on_leave_count' => $onLeaveCount,
                'not_clocked_in_count' => $notClockedInCount,
                'pending_leave_requests_count' => $pendingLeaveRequestsCount,
            ],
        ]);
    }

    public function attendances(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'status' => ['nullable', 'in:present,late,leave,sick,permit,absent'],
        ]);

        $now = CarbonImmutable::now('Asia/Jakarta');
        $startDate = isset($validated['start_date'])
            ? CarbonImmutable::parse($validated['start_date'], 'Asia/Jakarta')->startOfDay()
            : $now->startOfMonth()->startOfDay();
        $endDate = isset($validated['end_date'])
            ? CarbonImmutable::parse($validated['end_date'], 'Asia/Jakarta')->startOfDay()
            : $now->endOfMonth()->startOfDay();

        $reportData = $this->reportService->buildReportData(
            $startDate,
            $endDate,
            isset($validated['department_id']) ? (int) $validated['department_id'] : null,
            isset($validated['employee_id']) ? (int) $validated['employee_id'] : null,
            $validated['status'] ?? null,
        );

        return response()->json([
            'success' => true,
            'message' => 'Laporan absensi berhasil diambil',
            'data' => $reportData['summary'],
            'meta' => [
                'start_date' => $reportData['start_date'],
                'end_date' => $reportData['end_date'],
            ],
        ]);
    }

    public function export(Request $request): Response
    {
        $validated = $request->validate([
            'format' => ['required', 'in:xlsx,pdf'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'status' => ['nullable', 'in:present,late,leave,sick,permit,absent'],
        ]);

        $now = CarbonImmutable::now('Asia/Jakarta');
        $startDate = isset($validated['start_date'])
            ? CarbonImmutable::parse($validated['start_date'], 'Asia/Jakarta')->startOfDay()
            : $now->startOfMonth()->startOfDay();
        $endDate = isset($validated['end_date'])
            ? CarbonImmutable::parse($validated['end_date'], 'Asia/Jakarta')->startOfDay()
            : $now->endOfMonth()->startOfDay();

        try {
            $reportData = $this->reportService->buildReportData(
                $startDate,
                $endDate,
                isset($validated['department_id']) ? (int) $validated['department_id'] : null,
                isset($validated['employee_id']) ? (int) $validated['employee_id'] : null,
                $validated['status'] ?? null,
            );

            if ($validated['format'] === 'xlsx') {
                return $this->reportService->exportExcel($reportData);
            }

            return $this->reportService->exportPdf($reportData);
        } catch (Throwable $e) {
            Log::error('Export generation failed', [
                'format' => $validated['format'],
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menghasilkan dokumen laporan.',
                'error_code' => 'EXPORT_GENERATION_FAILED',
            ], 500);
        }
    }
}
