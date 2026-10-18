<?php

namespace App\Http\Requests\Staff;

use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStaffRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', Staff::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        return [
            'position_id' => [
                'required',
                'string',
                'exists:positions,id',
            ],
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique(Staff::class, 'email'),
            ],
            'phone' => [
                'nullable',
                'string',
                'max:20',
            ],
            'is_active' => [
                'boolean',
            ],
            'team_ids' => [
                'nullable',
                'array',
                'max:1',
            ],
            'team_ids.*' => [
                'string',
                'exists:teams,id',
            ],
            'services' => [
                'nullable',
                'array',
            ],
            'services.*' => [
                'string',
                'exists:services,id',
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'position_id.required' => 'Jabatan wajib dipilih.',
            'position_id.exists' => 'Jabatan yang dipilih tidak valid.',
        ];
    }
}
