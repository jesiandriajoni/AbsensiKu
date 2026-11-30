<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Attendance extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id',
        'shift_id',
        'leave_request_id',
        'attendance_date',
        'clock_in_at',
        'clock_out_at',
        'clock_in_photo_path',
        'clock_out_photo_path',
        'clock_in_notes',
        'clock_out_notes',
        'status',
        'late_minutes',
        'work_duration_minutes',
        'is_early_leave',
        'early_leave_minutes',
        'is_holiday_work',
        'is_corrected',
    ];

    protected $hidden = [
        'clock_in_photo_path',
        'clock_out_photo_path',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'clock_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
            'late_minutes' => 'integer',
            'work_duration_minutes' => 'integer',
            'is_early_leave' => 'boolean',
            'early_leave_minutes' => 'integer',
            'is_holiday_work' => 'boolean',
            'is_corrected' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    public function audits(): HasMany
    {
        return $this->hasMany(AttendanceAudit::class);
    }
}
