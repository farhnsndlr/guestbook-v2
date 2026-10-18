<?php

namespace App\Http\Requests\Staff;

use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStaffRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var Staff|null $staff */
        $staff = $this->route('staff');

        return $staff !== null && ($this->user()?->can('update', $staff) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        /** @var Staff|null $staff */
        $staff = $this->route('staff');
        $id = $staff?->id;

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
                Rule::unique(Staff::class, 'email')->ignore($id),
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
