<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Attendance;
use App\Models\AttendanceAudit;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Notifications\AttendanceCorrected;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

class AttendanceService
{
    public function __construct(
        private readonly ShiftService $shiftService,
        private readonly FileUploadService $fileUploadService,
    ) {
    }

    public function getTodayStatus(Employee $employee): array
    {
        $now = CarbonImmutable::now('Asia/Jakarta');
        $ctx = $this->shiftService->resolveWorkingShiftContext($employee, $now);

        $attendance = Attendance::query()
            ->where('employee_id', $employee->id)
            ->whereDate('attendance_date', $ctx['attendance_date'])
            ->first();

        $hasApprovedLeave = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $ctx['attendance_date'])
            ->whereDate('end_date', '>=', $ctx['attendance_date'])
            ->exists();

        $shift = $ctx['shift'];
        $canWorkToday = $shift !== null && (
            ($ctx['is_holiday'] && $shift->allow_holiday_work) ||
            (! $ctx['is_holiday'] && $ctx['is_work_day']) ||
            ($shift->allow_holiday_work && ! $ctx['is_work_day'])
        );

        $canClockIn = $employee->status === 'active'
            && $canWorkToday
            && ! $hasApprovedLeave
            && $attendance === null;

        $canClockOut = $employee->status === 'active'
            && $attendance !== null
            && $attendance->clock_in_at !== null
            && $attendance->clock_out_at === null;

        return [
            'server_time' => $now->toIso8601String(),
            'attendance_date' => $ctx['attendance_date'],
            'is_holiday' => $ctx['is_holiday'],
            'holiday_name' => $ctx['holiday_name'],
            'shift' => $shift ? [
                'id' => $shift->id,
                'name' => $shift->name,
                'code' => $shift->code,
                'clock_in_time' => $shift->clock_in_time,
                'clock_out_time' => $shift->clock_out_time,
                'late_tolerance_minutes' => $shift->late_tolerance_minutes,
                'is_overnight' => $shift->is_overnight,
            ] : null,
            'attendance' => $attendance ? $this->formatAttendance($attendance) : null,
            'can_clock_in' => $canClockIn,
            'can_clock_out' => $canClockOut,
        ];
    }

    public function clockIn(Employee $employee, UploadedFile $photo, ?string $notes = null): Attendance
    {
        if ($employee->status !== 'active') {
            throw new BusinessRuleException('Akun karyawan tidak aktif.', 'EMPLOYEE_INACTIVE', 403);
        }

        $now = CarbonImmutable::now('Asia/Jakarta');
        $ctx = $this->shiftService->resolveWorkingShiftContext($employee, $now);

        if (! $ctx['shift']) {
            throw new BusinessRuleException('Anda tidak memiliki jadwal shift aktif hari ini.', 'NO_ACTIVE_SHIFT', 422);
        }

        $shift = $ctx['shift'];
        $isHolidayWork = $ctx['is_holiday'] || ! $ctx['is_work_day'];
        if ($isHolidayWork && ! $shift->allow_holiday_work) {
            throw new BusinessRuleException('Hari ini bukan hari kerja aktif pada jadwal shift Anda.', 'NO_ACTIVE_SHIFT', 422);
        }

        $onLeave = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $ctx['attendance_date'])
            ->whereDate('end_date', '>=', $ctx['attendance_date'])
            ->exists();

        if ($onLeave) {
            throw new BusinessRuleException('Anda sedang berada dalam status cuti/izin/sakit yang disetujui.', 'ON_APPROVED_LEAVE', 422);
        }

        $deadline = $ctx['shift_start']->addMinutes($shift->late_tolerance_minutes);
        $isLate = $now->greaterThan($deadline);
        $lateMinutes = $isLate
            ? (int) floor($ctx['shift_start']->diffInSeconds($now) / 60)
            : 0;

        $storedPhotoPath = null;

        try {
            return DB::transaction(function () use ($employee, $shift, $ctx, $now, $isLate, $lateMinutes, $isHolidayWork, $notes, $photo, &$storedPhotoPath) {
                $attendance = Attendance::create([
                    'employee_id' => $employee->id,
                    'shift_id' => $shift->id,
                    'attendance_date' => $ctx['attendance_date'],
                    'clock_in_at' => $now->format('Y-m-d H:i:s'),
                    'clock_in_notes' => $notes,
                    'status' => $isLate ? 'late' : 'present',
                    'late_minutes' => $lateMinutes,
                    'work_duration_minutes' => 0,
                    'is_early_leave' => false,
                    'early_leave_minutes' => 0,
                    'is_holiday_work' => $isHolidayWork,
                    'is_corrected' => false,
                ]);

                $storedPhotoPath = $this->fileUploadService->storeSelfie($photo, $employee->id, $attendance->id, 'clock_in');
                $attendance->clock_in_photo_path = $storedPhotoPath;
                $attendance->save();

                return $attendance;
            });
        } catch (QueryException $e) {
            $this->fileUploadService->deleteIfExists($storedPhotoPath);
            if ($e->getCode() === '23000') {
                throw new BusinessRuleException('Anda sudah melakukan Clock-In pada tanggal kerja ini.', 'ALREADY_CLOCKED_IN', 409);
            }
            throw $e;
        } catch (Throwable $e) {
            $this->fileUploadService->deleteIfExists($storedPhotoPath);
            throw $e;
        }
    }

    public function clockOut(Employee $employee, UploadedFile $photo, ?string $notes = null): Attendance
    {
        if ($employee->status !== 'active') {
            throw new BusinessRuleException('Akun karyawan tidak aktif.', 'EMPLOYEE_INACTIVE', 403);
        }

        $now = CarbonImmutable::now('Asia/Jakarta');
        $ctx = $this->shiftService->resolveWorkingShiftContext($employee, $now);
        $storedPhotoPath = null;

        try {
            return DB::transaction(function () use ($employee, $ctx, $now, $notes, $photo, &$storedPhotoPath) {
                $attendance = Attendance::query()
                    ->where('employee_id', $employee->id)
                    ->whereDate('attendance_date', $ctx['attendance_date'])
                    ->lockForUpdate()
                    ->first();

                if (! $attendance || $attendance->clock_in_at === null) {
                    throw new BusinessRuleException('Anda belum melakukan Clock-In hari ini.', 'NOT_CLOCKED_IN', 422);
                }

                if ($attendance->clock_out_at !== null) {
                    throw new BusinessRuleException('Anda sudah melakukan Clock-Out hari ini.', 'ALREADY_CLOCKED_OUT', 409);
                }

                $clockIn = CarbonImmutable::parse($attendance->clock_in_at->format('Y-m-d H:i:s'), 'Asia/Jakarta');
                $workDuration = max(0, (int) floor($clockIn->diffInSeconds($now) / 60));

                $isEarlyLeave = false;
                $earlyLeaveMinutes = 0;

                if ($ctx['shift_end'] && $now->lessThan($ctx['shift_end'])) {
                    $isEarlyLeave = true;
                    $earlyLeaveMinutes = (int) floor($now->diffInSeconds($ctx['shift_end']) / 60);
                }

                $storedPhotoPath = $this->fileUploadService->storeSelfie($photo, $employee->id, $attendance->id, 'clock_out');

                $attendance->clock_out_at = $now->format('Y-m-d H:i:s');
                $attendance->clock_out_photo_path = $storedPhotoPath;
                $attendance->clock_out_notes = $notes;
                $attendance->work_duration_minutes = $workDuration;
                $attendance->is_early_leave = $isEarlyLeave;
                $attendance->early_leave_minutes = $earlyLeaveMinutes;
                $attendance->save();

                return $attendance;
            });
        } catch (Throwable $e) {
            $this->fileUploadService->deleteIfExists($storedPhotoPath);
            throw $e;
        }
    }

    public function correctAttendance(Attendance $attendance, array $data, int $actorId): Attendance
    {
        return DB::transaction(function () use ($attendance, $data, $actorId) {
            $locked = Attendance::query()
                ->with(['employee.user', 'shift'])
                ->where('id', $attendance->id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldValues = [
                'clock_in_at' => $locked->clock_in_at?->format('Y-m-d H:i:s'),
                'clock_out_at' => $locked->clock_out_at?->format('Y-m-d H:i:s'),
                'status' => $locked->status,
                'late_minutes' => $locked->late_minutes,
                'work_duration_minutes' => $locked->work_duration_minutes,
                'is_early_leave' => $locked->is_early_leave,
                'early_leave_minutes' => $locked->early_leave_minutes,
            ];

            $clockInAt = isset($data['clock_in_at']) && $data['clock_in_at'] !== null
                ? CarbonImmutable::parse($data['clock_in_at'], 'Asia/Jakarta')
                : ($locked->clock_in_at ? CarbonImmutable::parse($locked->clock_in_at->format('Y-m-d H:i:s'), 'Asia/Jakarta') : null);

            $clockOutAt = isset($data['clock_out_at']) && $data['clock_out_at'] !== null
                ? CarbonImmutable::parse($data['clock_out_at'], 'Asia/Jakarta')
                : ($locked->clock_out_at ? CarbonImmutable::parse($locked->clock_out_at->format('Y-m-d H:i:s'), 'Asia/Jakarta') : null);

            if ($clockInAt && $clockOutAt && $clockOutAt->lessThan($clockInAt)) {
                throw new BusinessRuleException('Waktu Clock-Out tidak boleh lebih awal dari Clock-In.', 'VALIDATION_ERROR', 422);
            }

            $shift = $locked->shift ?? $this->shiftService->resolveShiftForDate($locked->employee, $locked->attendance_date);
            $ctx = $this->shiftService->buildContext($shift, CarbonImmutable::parse($locked->attendance_date->format('Y-m-d'), 'Asia/Jakarta'));

            $lateMinutes = 0;
            $workDurationMinutes = 0;
            $isEarlyLeave = false;
            $earlyLeaveMinutes = 0;

            if ($clockInAt && $ctx['shift_start'] && $shift) {
                $deadline = $ctx['shift_start']->addMinutes($shift->late_tolerance_minutes);
                if ($clockInAt->greaterThan($deadline)) {
                    $lateMinutes = (int) floor($ctx['shift_start']->diffInSeconds($clockInAt) / 60);
                }
            }

            if ($clockInAt && $clockOutAt) {
                $workDurationMinutes = max(0, (int) floor($clockInAt->diffInSeconds($clockOutAt) / 60));
                if ($ctx['shift_end'] && $clockOutAt->lessThan($ctx['shift_end'])) {
                    $isEarlyLeave = true;
                    $earlyLeaveMinutes = (int) floor($clockOutAt->diffInSeconds($ctx['shift_end']) / 60);
                }
            }

            $locked->clock_in_at = $clockInAt?->format('Y-m-d H:i:s');
            $locked->clock_out_at = $clockOutAt?->format('Y-m-d H:i:s');
            $locked->status = $data['status'];
            $locked->late_minutes = $lateMinutes;
            $locked->work_duration_minutes = $workDurationMinutes;
            $locked->is_early_leave = $isEarlyLeave;
            $locked->early_leave_minutes = $earlyLeaveMinutes;
            $locked->is_corrected = true;
            $locked->save();

            $newValues = [
                'clock_in_at' => $locked->clock_in_at?->format('Y-m-d H:i:s'),
                'clock_out_at' => $locked->clock_out_at?->format('Y-m-d H:i:s'),
                'status' => $locked->status,
                'late_minutes' => $locked->late_minutes,
                'work_duration_minutes' => $locked->work_duration_minutes,
                'is_early_leave' => $locked->is_early_leave,
                'early_leave_minutes' => $locked->early_leave_minutes,
            ];

            AttendanceAudit::create([
                'attendance_id' => $locked->id,
                'actor_id' => $actorId,
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'reason' => $data['reason'],
                'created_at' => CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s'),
            ]);

            if ($locked->employee?->user) {
                $locked->employee->user->notify(new AttendanceCorrected($locked, $data['reason']));
            }

            return $locked->fresh(['employee.department', 'employee.position', 'shift']);
        });
    }

    public function formatAttendance(Attendance $attendance): array
    {
        return [
            'id' => $attendance->id,
            'employee_id' => $attendance->employee_id,
            'attendance_date' => $attendance->attendance_date?->format('Y-m-d'),
            'clock_in_at' => $attendance->clock_in_at?->setTimezone('Asia/Jakarta')->toIso8601String(),
            'clock_out_at' => $attendance->clock_out_at?->setTimezone('Asia/Jakarta')->toIso8601String(),
            'clock_in_notes' => $attendance->clock_in_notes,
            'clock_out_notes' => $attendance->clock_out_notes,
            'status' => $attendance->status,
            'late_minutes' => $attendance->late_minutes,
            'work_duration_minutes' => $attendance->work_duration_minutes,
            'is_early_leave' => $attendance->is_early_leave,
            'early_leave_minutes' => $attendance->early_leave_minutes,
            'is_holiday_work' => $attendance->is_holiday_work,
            'is_corrected' => $attendance->is_corrected,
            'clock_in_photo_url' => $attendance->clock_in_photo_path
                ? "/api/v1/attendances/{$attendance->id}/photo/clock_in"
                : null,
            'clock_out_photo_url' => $attendance->clock_out_photo_path
                ? "/api/v1/attendances/{$attendance->id}/photo/clock_out"
                : null,
        ];
    }
}
