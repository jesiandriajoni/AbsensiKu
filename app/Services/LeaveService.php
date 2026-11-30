<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveQuota;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\LeaveRequestApproved;
use App\Notifications\LeaveRequestCancelled;
use App\Notifications\LeaveRequestRejected;
use App\Notifications\LeaveRequestSubmitted;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

class LeaveService
{
    public function __construct(
        private readonly ShiftService $shiftService,
        private readonly FileUploadService $fileUploadService,
    ) {
    }

    public function getOrCreateQuota(Employee $employee, int $year): LeaveQuota
    {
        return LeaveQuota::query()->firstOrCreate(
            ['employee_id' => $employee->id, 'year' => $year],
            ['total_days' => 12, 'used_days' => 0]
        );
    }

    public function calculateEffectiveDates(Employee $employee, CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $holidays = Holiday::query()
            ->whereDate('date', '>=', $startDate->format('Y-m-d'))
            ->whereDate('date', '<=', $endDate->format('Y-m-d'))
            ->pluck('date')
            ->map(fn ($d) => $d instanceof \Carbon\CarbonInterface ? $d->format('Y-m-d') : (string) $d)
            ->flip()
            ->all();

        $effectiveDates = [];
        $cursor = $startDate;

        while ($cursor->lessThanOrEqualTo($endDate)) {
            $dateStr = $cursor->format('Y-m-d');
            if (! isset($holidays[$dateStr])) {
                $shift = $this->shiftService->resolveShiftForDate($employee, $cursor);
                $workDays = $shift?->work_days ?? [1, 2, 3, 4, 5];
                if (in_array($cursor->isoWeekday(), $workDays, true)) {
                    $effectiveDates[] = $cursor;
                }
            }
            $cursor = $cursor->addDay();
        }

        return $effectiveDates;
    }

    public function submit(Employee $employee, array $data, ?UploadedFile $attachment = null): LeaveRequest
    {
        if ($employee->status !== 'active') {
            throw new BusinessRuleException('Akun karyawan tidak aktif.', 'EMPLOYEE_INACTIVE', 403);
        }

        $startDate = CarbonImmutable::parse($data['start_date'], 'Asia/Jakarta')->startOfDay();
        $endDate = CarbonImmutable::parse($data['end_date'], 'Asia/Jakarta')->startOfDay();

        $overlap = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $endDate->format('Y-m-d'))
            ->whereDate('end_date', '>=', $startDate->format('Y-m-d'))
            ->exists();

        if ($overlap) {
            throw new BusinessRuleException(
                'Rentang tanggal beririsan dengan pengajuan izin/cuti Anda yang masih pending atau sudah disetujui.',
                'DATE_OVERLAP',
                422
            );
        }

        $effectiveDates = $this->calculateEffectiveDates($employee, $startDate, $endDate);
        $effectiveDays = count($effectiveDates);

        if ($effectiveDays < 1) {
            throw new BusinessRuleException(
                'Tidak ada hari kerja efektif pada rentang tanggal yang dipilih.',
                'NO_EFFECTIVE_WORK_DAYS',
                422
            );
        }

        if ($data['type'] === 'annual_leave') {
            $quota = $this->getOrCreateQuota($employee, (int) $startDate->format('Y'));
            if ($quota->remaining_days < $effectiveDays) {
                throw new BusinessRuleException(
                    sprintf('Kuota cuti tahunan tidak mencukupi (sisa %d hari, diajukan %d hari).', $quota->remaining_days, $effectiveDays),
                    'INSUFFICIENT_LEAVE_QUOTA',
                    422
                );
            }
        }

        $storedAttachmentPath = null;

        try {
            $leaveRequest = DB::transaction(function () use ($employee, $data, $startDate, $endDate, $effectiveDays, $attachment, &$storedAttachmentPath) {
                if ($attachment !== null) {
                    $storedAttachmentPath = $this->fileUploadService->storeLeaveAttachment($attachment);
                }

                return LeaveRequest::create([
                    'employee_id' => $employee->id,
                    'type' => $data['type'],
                    'start_date' => $startDate->format('Y-m-d'),
                    'end_date' => $endDate->format('Y-m-d'),
                    'effective_days' => $effectiveDays,
                    'reason' => $data['reason'],
                    'attachment_path' => $storedAttachmentPath,
                    'status' => 'pending',
                ]);
            });
        } catch (Throwable $e) {
            $this->fileUploadService->deleteIfExists($storedAttachmentPath);
            throw $e;
        }

        $admins = User::query()->where('role', 'admin_hrd')->where('is_active', true)->get();
        if ($admins->isNotEmpty()) {
            Notification::send($admins, new LeaveRequestSubmitted($leaveRequest->load('employee')));
        }

        return $leaveRequest;
    }

    public function approve(LeaveRequest $leaveRequest, int $actorId, ?string $notes = null): LeaveRequest
    {
        return DB::transaction(function () use ($leaveRequest, $actorId, $notes) {
            $locked = LeaveRequest::query()
                ->with('employee.user')
                ->where('id', $leaveRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'pending') {
                throw new BusinessRuleException('Pengajuan ini sudah diproses sebelumnya.', 'CONFLICT', 409);
            }

            if ($locked->type === 'annual_leave') {
                $year = (int) $locked->start_date->format('Y');
                $this->getOrCreateQuota($locked->employee, $year);

                $quota = LeaveQuota::query()
                    ->where('employee_id', $locked->employee_id)
                    ->where('year', $year)
                    ->lockForUpdate()
                    ->firstOrFail();

                $remaining = $quota->total_days - $quota->used_days;
                if ($remaining < $locked->effective_days) {
                    throw new BusinessRuleException(
                        'Kuota cuti tahunan karyawan tidak mencukupi saat persetujuan.',
                        'INSUFFICIENT_LEAVE_QUOTA',
                        422
                    );
                }

                $quota->used_days += $locked->effective_days;
                $quota->save();
            }

            $now = CarbonImmutable::now('Asia/Jakarta');
            $locked->status = 'approved';
            $locked->approved_by = $actorId;
            $locked->approved_at = $now->format('Y-m-d H:i:s');
            $locked->approval_notes = $notes;
            $locked->save();

            $attendanceStatus = match ($locked->type) {
                'annual_leave' => 'leave',
                'sick' => 'sick',
                'permit' => 'permit',
            };

            $effectiveDates = $this->calculateEffectiveDates(
                $locked->employee,
                CarbonImmutable::parse($locked->start_date->format('Y-m-d'), 'Asia/Jakarta'),
                CarbonImmutable::parse($locked->end_date->format('Y-m-d'), 'Asia/Jakarta')
            );

            foreach ($effectiveDates as $date) {
                $dateStr = $date->format('Y-m-d');
                $existing = Attendance::query()
                    ->where('employee_id', $locked->employee_id)
                    ->whereDate('attendance_date', $dateStr)
                    ->first();

                if (! $existing) {
                    $shift = $this->shiftService->resolveShiftForDate($locked->employee, $date);
                    Attendance::create([
                        'employee_id' => $locked->employee_id,
                        'shift_id' => $shift?->id,
                        'leave_request_id' => $locked->id,
                        'attendance_date' => $dateStr,
                        'status' => $attendanceStatus,
                        'late_minutes' => 0,
                        'work_duration_minutes' => 0,
                        'is_early_leave' => false,
                        'early_leave_minutes' => 0,
                        'is_holiday_work' => false,
                        'is_corrected' => false,
                    ]);
                }
            }

            if ($locked->employee?->user) {
                $locked->employee->user->notify(new LeaveRequestApproved($locked));
            }

            return $locked->fresh('employee');
        });
    }

    public function reject(LeaveRequest $leaveRequest, int $actorId, string $reason): LeaveRequest
    {
        return DB::transaction(function () use ($leaveRequest, $actorId, $reason) {
            $locked = LeaveRequest::query()
                ->with('employee.user')
                ->where('id', $leaveRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'pending') {
                throw new BusinessRuleException('Pengajuan ini sudah diproses sebelumnya.', 'CONFLICT', 409);
            }

            $locked->status = 'rejected';
            $locked->rejected_by = $actorId;
            $locked->rejected_at = CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s');
            $locked->rejection_reason = $reason;
            $locked->save();

            if ($locked->employee?->user) {
                $locked->employee->user->notify(new LeaveRequestRejected($locked));
            }

            return $locked->fresh('employee');
        });
    }

    public function cancelByEmployee(LeaveRequest $leaveRequest, int $actorId): LeaveRequest
    {
        return DB::transaction(function () use ($leaveRequest, $actorId) {
            $locked = LeaveRequest::query()
                ->with('employee')
                ->where('id', $leaveRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, ['pending', 'approved'], true)) {
                throw new BusinessRuleException('Pengajuan yang sudah ditolak atau dibatalkan tidak dapat dibatalkan lagi.', 'VALIDATION_ERROR', 422);
            }

            $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
            if ($locked->status === 'approved' && ! CarbonImmutable::parse($locked->start_date->format('Y-m-d'), 'Asia/Jakarta')->greaterThan($today)) {
                throw new BusinessRuleException('Pengajuan yang sudah disetujui hanya dapat dibatalkan sebelum tanggal mulai.', 'VALIDATION_ERROR', 422);
            }

            $wasApproved = $locked->status === 'approved';
            $quotaRefunded = false;

            if ($wasApproved && $locked->type === 'annual_leave') {
                $year = (int) $locked->start_date->format('Y');
                $quota = LeaveQuota::query()
                    ->where('employee_id', $locked->employee_id)
                    ->where('year', $year)
                    ->lockForUpdate()
                    ->first();

                if ($quota) {
                    $quota->used_days = max(0, $quota->used_days - $locked->effective_days);
                    $quota->save();
                    $quotaRefunded = true;
                }
            }

            if ($wasApproved) {
                $this->cleanupAutoAttendances($locked->id);
            }

            $locked->status = 'cancelled';
            $locked->cancelled_by = $actorId;
            $locked->cancelled_at = CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s');
            $locked->cancellation_reason = 'Dibatalkan oleh karyawan.';
            $locked->save();

            $admins = User::query()->where('role', 'admin_hrd')->where('is_active', true)->get();
            if ($admins->isNotEmpty()) {
                Notification::send($admins, new LeaveRequestCancelled($locked, $quotaRefunded, false));
            }

            return $locked->fresh('employee');
        });
    }

    public function revokeByAdmin(LeaveRequest $leaveRequest, int $actorId, string $reason): LeaveRequest
    {
        return DB::transaction(function () use ($leaveRequest, $actorId, $reason) {
            $locked = LeaveRequest::query()
                ->with('employee.user')
                ->where('id', $leaveRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'approved') {
                throw new BusinessRuleException('Hanya pengajuan berstatus approved yang dapat di-revoke.', 'CONFLICT', 409);
            }

            $quotaRefunded = false;
            if ($locked->type === 'annual_leave') {
                $year = (int) $locked->start_date->format('Y');
                $quota = LeaveQuota::query()
                    ->where('employee_id', $locked->employee_id)
                    ->where('year', $year)
                    ->lockForUpdate()
                    ->first();

                if ($quota) {
                    $quota->used_days = max(0, $quota->used_days - $locked->effective_days);
                    $quota->save();
                    $quotaRefunded = true;
                }
            }

            $this->cleanupAutoAttendances($locked->id);

            $locked->status = 'cancelled';
            $locked->cancelled_by = $actorId;
            $locked->cancelled_at = CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s');
            $locked->cancellation_reason = $reason;
            $locked->save();

            if ($locked->employee?->user) {
                $locked->employee->user->notify(new LeaveRequestCancelled($locked, $quotaRefunded, true));
            }

            return $locked->fresh('employee');
        });
    }

    private function cleanupAutoAttendances(int $leaveRequestId): void
    {
        Attendance::query()
            ->where('leave_request_id', $leaveRequestId)
            ->whereNull('clock_in_at')
            ->where('is_corrected', false)
            ->delete();
    }
}
