<?php

namespace App\Notifications;

use App\Models\LeaveRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class LeaveRequestRejected extends Notification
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
        return [
            'title' => 'Pengajuan Ditolak',
            'message' => sprintf(
                'Pengajuan %s Anda (%s s.d. %s) ditolak. Alasan: %s',
                $this->leaveRequest->type,
                $this->leaveRequest->start_date->format('Y-m-d'),
                $this->leaveRequest->end_date->format('Y-m-d'),
                $this->leaveRequest->rejection_reason
            ),
            'leave_request_id' => $this->leaveRequest->id,
            'status' => 'rejected',
        ];
    }
}
