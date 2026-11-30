<?php

namespace App\Http\Requests\Master;

use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $employee = $this->route('employee');
        $empId = $employee instanceof Employee ? $employee->id : $employee;
        $userId = $employee instanceof Employee ? $employee->user_id : null;

        return [
            'employee_code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('employees', 'employee_code')->ignore($empId),
                Rule::unique('users', 'username')->ignore($userId),
            ],
            'full_name' => ['required', 'string', 'max:150'],
            'email' => [
                'required',
                'email',
                'max:191',
                Rule::unique('employees', 'email')->ignore($empId),
                Rule::unique('users', 'email')->ignore($userId),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'position_id' => ['required', 'integer', 'exists:positions,id'],
            'role' => ['sometimes', 'in:admin_hrd,employee'],
            'join_date' => ['required', 'date_format:Y-m-d'],
            'annual_leave_quota' => ['sometimes', 'integer', 'min:0', 'max:60'],
        ];
    }
}
