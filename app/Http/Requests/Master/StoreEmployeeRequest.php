<?php

namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class StoreEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'employee_code' => ['required', 'string', 'max:50', 'unique:employees,employee_code', 'unique:users,username'],
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191', 'unique:employees,email', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'position_id' => ['required', 'integer', 'exists:positions,id'],
            'role' => ['required', 'in:admin_hrd,employee'],
            'join_date' => ['required', 'date_format:Y-m-d'],
            'initial_password' => ['required', 'string', Password::min(8)->letters()->numbers()],
            'annual_leave_quota' => ['sometimes', 'integer', 'min:0', 'max:60'],
        ];
    }
}
