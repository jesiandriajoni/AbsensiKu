<?php

namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('position')?->id ?? $this->route('position');

        return [
            'code' => ['required', 'string', 'max:32', Rule::unique('positions', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:100', Rule::unique('positions', 'name')->ignore($id)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
