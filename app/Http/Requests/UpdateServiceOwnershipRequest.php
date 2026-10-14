<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateServiceOwnershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('services.ownership.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'team_id' => [
                'required',
                'uuid',
                Rule::exists('teams', 'id')->where(fn ($query) => $query->where('is_active', true)->whereNull('deleted_at')),
            ],
            'staff_ids' => ['nullable', 'array'],
            'staff_ids.*' => [
                'uuid',
                Rule::exists('staff', 'id')->where(fn ($query) => $query->where('is_active', true)->whereNull('deleted_at')),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'team_id.required' => 'Unit kerja penanggung jawab wajib dipilih.',
            'team_id.exists' => 'Unit kerja penanggung jawab tidak valid atau tidak aktif.',
            'staff_ids.*.exists' => 'Satu atau lebih pegawai tidak valid atau tidak aktif.',
        ];
    }
}
