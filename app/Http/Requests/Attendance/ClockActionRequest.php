<?php

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;

class ClockActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'photo' => [
                'required',
                'file',
                'max:2048',
                'mimes:jpeg,jpg,webp',
                'dimensions:min_width=320,min_height=240,max_width=4096,max_height=4096',
            ],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
