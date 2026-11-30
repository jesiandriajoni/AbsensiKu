<?php

namespace App\Notifications;

use App\Models\LeaveRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class LeaveRequestApproved extends Notification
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
            'title' => 'Pengajuan Disetujui',
            'message' => sprintf(
                'Pengajuan %s Anda (%s s.d. %s) telah disetujui.',
                $this->leaveRequest->type,
                $this->leaveRequest->start_date->format('Y-m-d'),
                $this->leaveRequest->end_date->format('Y-m-d')
            ),
            'leave_request_id' => $this->leaveRequest->id,
            'status' => 'approved',
        ];
    }
}
