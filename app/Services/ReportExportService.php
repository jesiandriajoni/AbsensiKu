<?php

namespace App\Services;

use App\Exports\AttendanceReportExport;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Holiday;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class ReportExportService
{
    public function __construct(
        private readonly ShiftService $shiftService,
    ) {
    }

    public static function sanitizeSpreadsheetCell(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (preg_match('/^[=+\-@\t\r]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }

    public function buildReportData(
        CarbonImmutable $startDate,
        CarbonImmutable $endDate,
        ?int $departmentId = null,
        ?int $employeeId = null,
        ?string $status = null,
    ): array {
        $employeesQuery = Employee::query()
            ->with(['department', 'position'])
            ->orderBy('full_name');

        if ($departmentId !== null) {
            $employeesQuery->where('department_id', $departmentId);
        }

        if ($employeeId !== null) {
            $employeesQuery->where('id', $employeeId);
        }

        $employees = $employeesQuery->get();

        $attendancesQuery = Attendance::query()
            ->with(['employee.department', 'employee.position', 'shift'])
            ->whereDate('attendance_date', '>=', $startDate->format('Y-m-d'))
            ->whereDate('attendance_date', '<=', $endDate->format('Y-m-d'))
            ->orderBy('attendance_date')
            ->orderBy('employee_id');

        if ($departmentId !== null) {
            $attendancesQuery->whereHas('employee', fn ($q) => $q->where('department_id', $departmentId));
        }

        if ($employeeId !== null) {
            $attendancesQuery->where('employee_id', $employeeId);
        }

        if ($status !== null && $status !== '') {
            $attendancesQuery->where('status', $status);
        }

        $attendances = $attendancesQuery->get();
        $attendanceByEmpDate = [];
        foreach ($attendances as $att) {
            $attendanceByEmpDate[$att->employee_id][$att->attendance_date->format('Y-m-d')] = $att;
        }

        $holidays = Holiday::query()
            ->whereDate('date', '>=', $startDate->format('Y-m-d'))
            ->whereDate('date', '<=', $endDate->format('Y-m-d'))
            ->pluck('date')
            ->map(fn ($d) => $d->format('Y-m-d'))
            ->flip()
            ->all();

        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $summary = [];

        foreach ($employees as $emp) {
            $effectiveWorkDays = 0;
            $present = 0;
            $late = 0;
            $totalLateMinutes = 0;
            $earlyLeave = 0;
            $permit = 0;
            $sick = 0;
            $leave = 0;
            $absent = 0;
            $totalWorkMinutes = 0;

            $cursor = $startDate;
            while ($cursor->lessThanOrEqualTo($endDate)) {
                $dateStr = $cursor->format('Y-m-d');
                $isHoliday = isset($holidays[$dateStr]);
                $shift = $this->shiftService->resolveShiftForDate($emp, $cursor);
                $workDays = $shift?->work_days ?? [1, 2, 3, 4, 5];
                $isWorkDay = ! $isHoliday && in_array($cursor->isoWeekday(), $workDays, true);

                if ($isWorkDay) {
                    $effectiveWorkDays++;
                }

                $att = $attendanceByEmpDate[$emp->id][$dateStr] ?? null;
                if ($att) {
                    match ($att->status) {
                        'present' => $present++,
                        'late' => $late++,
                        'permit' => $permit++,
                        'sick' => $sick++,
                        'leave' => $leave++,
                        'absent' => $absent++,
                        default => null,
                    };
                    $totalLateMinutes += $att->late_minutes;
                    if ($att->is_early_leave) {
                        $earlyLeave++;
                    }
                    $totalWorkMinutes += $att->work_duration_minutes;
                } elseif ($isWorkDay && $cursor->lessThan($today) && $emp->status === 'active' && ($status === null || $status === '' || $status === 'absent')) {
                    $absent++;
                }

                $cursor = $cursor->addDay();
            }

            $summary[] = [
                'employee_id' => $emp->id,
                'employee_code' => $emp->employee_code,
                'full_name' => $emp->full_name,
                'department' => $emp->department?->name ?? '-',
                'position' => $emp->position?->name ?? '-',
                'effective_work_days' => $effectiveWorkDays,
                'present_count' => $present,
                'late_count' => $late,
                'total_late_minutes' => $totalLateMinutes,
                'early_leave_count' => $earlyLeave,
                'permit_count' => $permit,
                'sick_count' => $sick,
                'leave_count' => $leave,
                'absent_count' => $absent,
                'total_work_hours' => round($totalWorkMinutes / 60, 2),
            ];
        }

        return [
            'summary' => $summary,
            'details' => $attendances,
            'start_date' => $startDate->format('Y-m-d'),
            'end_date' => $endDate->format('Y-m-d'),
        ];
    }

    public function exportExcel(array $reportData): BinaryFileResponse
    {
        $filename = sprintf(
            'laporan-absensi-%s-%s.xlsx',
            str_replace('-', '', $reportData['start_date']),
            str_replace('-', '', $reportData['end_date'])
        );

        return Excel::download(
            new AttendanceReportExport($reportData['summary'], $reportData['details']),
            $filename
        );
    }

    public function exportPdf(array $reportData): Response
    {
        $filename = sprintf(
            'laporan-absensi-%s-%s.pdf',
            str_replace('-', '', $reportData['start_date']),
            str_replace('-', '', $reportData['end_date'])
        );

        $pdf = Pdf::loadView('exports.attendance-report-pdf', [
            'summary' => $reportData['summary'],
            'startDate' => $reportData['start_date'],
            'endDate' => $reportData['end_date'],
            'printedAt' => CarbonImmutable::now('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB',
        ]);

        $pdf->setPaper('a4', 'landscape');
        $pdf->setOption('isRemoteEnabled', false);

        return $pdf->download($filename);
    }
}
