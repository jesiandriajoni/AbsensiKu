<?php

namespace App\Notifications;

use App\Models\Attendance;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class AttendanceCorrected extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Attendance $attendance,
        public readonly string $reason,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Data Absensi Dikoreksi',
            'message' => sprintf(
                'Absensi Anda tanggal %s telah dikoreksi oleh Admin/HRD (Status: %s). Alasan: %s',
                $this->attendance->attendance_date->format('Y-m-d'),
                $this->attendance->status,
                $this->reason
            ),
            'attendance_id' => $this->attendance->id,
            'attendance_date' => $this->attendance->attendance_date->format('Y-m-d'),
        ];
    }
}
