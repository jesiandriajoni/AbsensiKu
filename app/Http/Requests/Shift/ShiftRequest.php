<?php

namespace App\Http\Requests\Shift;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('shift')?->id ?? $this->route('shift');

        return [
            'code' => ['required', 'string', 'max:32', Rule::unique('shifts', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:100', Rule::unique('shifts', 'name')->ignore($id)],
            'clock_in_time' => ['required', 'date_format:H:i:s'],
            'clock_out_time' => ['required', 'date_format:H:i:s'],
            'late_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'work_days' => ['required', 'array', 'min:1'],
            'work_days.*' => ['integer', 'between:1,7'],
            'allow_holiday_work' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
