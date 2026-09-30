<?php

namespace App\Http\Requests\Team;

use App\Models\Staff;
use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTeamMembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        $team = $this->route('team');

        return $team instanceof Team && ($this->user()?->can('manageMembers', $team) ?? false);
    }

    public function rules(): array
    {
        return [
            'staff_ids' => ['required', 'array'],
            'staff_ids.*' => ['uuid', 'distinct', Rule::exists(Staff::class, 'id')->where('is_active', true)->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        return ['staff_ids.required' => 'Daftar anggota wajib dikirim.', 'staff_ids.array' => 'Anggota harus berupa daftar.', 'staff_ids.*.distinct' => 'Pegawai tidak boleh duplikat.', 'staff_ids.*.exists' => 'Pegawai tidak aktif atau tidak ditemukan.'];
    }
}
