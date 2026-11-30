<?php

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;

class CorrectAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'clock_in_at' => ['nullable', 'date_format:Y-m-d H:i:s'],
            'clock_out_at' => ['nullable', 'date_format:Y-m-d H:i:s', 'after_or_equal:clock_in_at'],
            'status' => ['required', 'in:present,late,leave,sick,permit,absent'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }
}
