<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ShiftService
{
    public function resolveShiftForDate(Employee $employee, CarbonInterface $date): ?Shift
    {
        $dateString = $date->format('Y-m-d');

        $assignment = ShiftAssignment::query()
            ->with('shift')
            ->where('employee_id', $employee->id)
            ->where('effective_from', '<=', $dateString)
            ->where(function ($query) use ($dateString) {
                $query->whereNull('effective_to')
                    ->orWhere('effective_to', '>=', $dateString);
            })
            ->whereHas('shift', fn ($q) => $q->where('is_active', true))
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        return $assignment?->shift;
    }

    public function resolveWorkingShiftContext(Employee $employee, CarbonImmutable $now): array
    {
        $today = $now->startOfDay();
        $yesterday = $today->subDay();

        // Check if employee has an open overnight attendance from yesterday
        $openYesterday = Attendance::query()
            ->with('shift')
            ->where('employee_id', $employee->id)
            ->whereDate('attendance_date', $yesterday->format('Y-m-d'))
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->first();

        if ($openYesterday && $openYesterday->shift && $openYesterday->shift->is_overnight) {
            return $this->buildContext($openYesterday->shift, $yesterday);
        }

        // Check if current time falls in yesterday's overnight shift window before clock_out_time + 4h
        $yesterdayShift = $this->resolveShiftForDate($employee, $yesterday);
        if ($yesterdayShift && $yesterdayShift->is_overnight) {
            $yesterdayEnd = CarbonImmutable::parse($yesterday->format('Y-m-d').' '.$yesterdayShift->clock_out_time, 'Asia/Jakarta')->addDay();
            if ($now->lessThanOrEqualTo($yesterdayEnd->addHours(4))) {
                $yesterdayWorkDays = $yesterdayShift->work_days ?? [1, 2, 3, 4, 5];
                if (in_array($yesterday->isoWeekday(), $yesterdayWorkDays, true)) {
                    return $this->buildContext($yesterdayShift, $yesterday);
                }
            }
        }

        $todayShift = $this->resolveShiftForDate($employee, $today);

        return $this->buildContext($todayShift, $today);
    }

    public function buildContext(?Shift $shift, CarbonImmutable $attendanceDate): array
    {
        $dateString = $attendanceDate->format('Y-m-d');
        $holiday = Holiday::query()->whereDate('date', $dateString)->first();

        if (! $shift) {
            return [
                'shift' => null,
                'attendance_date' => $dateString,
                'is_holiday' => $holiday !== null,
                'holiday_name' => $holiday?->name,
                'is_work_day' => false,
                'shift_start' => null,
                'shift_end' => null,
            ];
        }

        $workDays = $shift->work_days ?? [1, 2, 3, 4, 5];
        $isWorkDay = in_array($attendanceDate->isoWeekday(), $workDays, true);

        $shiftStart = CarbonImmutable::parse($dateString.' '.$shift->clock_in_time, 'Asia/Jakarta');
        $shiftEnd = CarbonImmutable::parse($dateString.' '.$shift->clock_out_time, 'Asia/Jakarta');
        if ($shift->is_overnight || $shiftEnd->lessThanOrEqualTo($shiftStart)) {
            $shiftEnd = $shiftEnd->addDay();
        }

        return [
            'shift' => $shift,
            'attendance_date' => $dateString,
            'is_holiday' => $holiday !== null,
            'holiday_name' => $holiday?->name,
            'is_work_day' => $isWorkDay,
            'shift_start' => $shiftStart,
            'shift_end' => $shiftEnd,
        ];
    }

    public function assignShift(array $data, int $actorId): Collection
    {
        $shift = Shift::query()->where('id', $data['shift_id'])->where('is_active', true)->first();
        if (! $shift) {
            throw new BusinessRuleException('Template shift tidak ditemukan atau tidak aktif.', 'RESOURCE_NOT_FOUND', 404);
        }

        $effectiveFrom = $data['effective_from'];
        $effectiveTo = $data['effective_to'] ?? null;

        return DB::transaction(function () use ($data, $effectiveFrom, $effectiveTo, $actorId) {
            $created = collect();

            foreach ($data['employee_ids'] as $employeeId) {
                $overlap = ShiftAssignment::query()
                    ->where('employee_id', $employeeId)
                    ->where(function ($query) use ($effectiveFrom, $effectiveTo) {
                        if ($effectiveTo === null) {
                            $query->whereNull('effective_to')
                                ->orWhere('effective_to', '>=', $effectiveFrom);
                        } else {
                            $query->where('effective_from', '<=', $effectiveTo)
                                ->where(function ($q) use ($effectiveFrom) {
                                    $q->whereNull('effective_to')
                                        ->orWhere('effective_to', '>=', $effectiveFrom);
                                });
                        }
                    })
                    ->exists();

                if ($overlap) {
                    throw new BusinessRuleException(
                        sprintf('Jadwal shift untuk karyawan ID %d bertumpukan dengan jadwal yang sudah ada.', $employeeId),
                        'SCHEDULE_OVERLAP',
                        422
                    );
                }

                $created->push(ShiftAssignment::create([
                    'employee_id' => $employeeId,
                    'shift_id' => $data['shift_id'],
                    'effective_from' => $effectiveFrom,
                    'effective_to' => $effectiveTo,
                    'assigned_by' => $actorId,
                    'notes' => $data['notes'] ?? null,
                ]));
            }

            return $created;
        });
    }
}
