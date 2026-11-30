<?php

namespace App\Notifications;

use App\Models\LeaveRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class LeaveRequestCancelled extends Notification
{
    use Queueable;

    public function __construct(
        public readonly LeaveRequest $leaveRequest,
        public readonly bool $quotaRefunded = false,
        public readonly bool $revokedByAdmin = false,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $refundNote = $this->quotaRefunded
            ? sprintf(' Kuota cuti sebanyak %d hari telah dikembalikan.', $this->leaveRequest->effective_days)
            : '';

        $actorLabel = $this->revokedByAdmin ? 'dibatalkan (revoke) oleh Admin/HRD' : 'dibatalkan';

        return [
            'title' => 'Pengajuan Dibatalkan',
            'message' => sprintf(
                'Pengajuan %s (%s s.d. %s) telah %s.%s',
                $this->leaveRequest->type,
                $this->leaveRequest->start_date->format('Y-m-d'),
                $this->leaveRequest->end_date->format('Y-m-d'),
                $actorLabel,
                $refundNote
            ),
            'leave_request_id' => $this->leaveRequest->id,
            'status' => 'cancelled',
            'quota_refunded' => $this->quotaRefunded,
        ];
    }
}
