<?php

namespace App\Http\Requests\Team;

use App\Models\Service;
use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTeamServicesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $team = $this->route('team');

        return $team instanceof Team && ($this->user()?->can('manageServices', $team) ?? false);
    }

    public function rules(): array
    {
        return [
            'service_ids' => ['required', 'array'],
            'service_ids.*' => ['uuid', 'distinct', Rule::exists(Service::class, 'id')->where('is_active', true)->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        return ['service_ids.required' => 'Daftar layanan wajib dikirim.', 'service_ids.array' => 'Layanan harus berupa daftar.', 'service_ids.*.distinct' => 'Layanan tidak boleh duplikat.', 'service_ids.*.exists' => 'Layanan tidak aktif atau tidak ditemukan.'];
    }
}
