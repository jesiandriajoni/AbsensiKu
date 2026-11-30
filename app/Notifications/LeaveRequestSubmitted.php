<?php

namespace App\Notifications;

use App\Models\LeaveRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class LeaveRequestSubmitted extends Notification
{
    use Queueable;

    public function __construct(public readonly LeaveRequest $leaveRequest)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $employee = $this->leaveRequest->employee;

        return [
            'title' => 'Pengajuan Izin/Cuti Baru',
            'message' => sprintf(
                '%s mengajukan %s (%s s.d. %s, %d hari kerja).',
                $employee?->full_name ?? 'Karyawan',
                $this->leaveRequest->type,
                $this->leaveRequest->start_date->format('Y-m-d'),
                $this->leaveRequest->end_date->format('Y-m-d'),
                $this->leaveRequest->effective_days
            ),
            'leave_request_id' => $this->leaveRequest->id,
            'type' => $this->leaveRequest->type,
        ];
    }
}
