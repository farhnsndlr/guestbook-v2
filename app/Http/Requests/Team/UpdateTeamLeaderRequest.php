<?php

namespace App\Http\Requests\Team;

use App\Models\Staff;
use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTeamLeaderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $team = $this->route('team');

        return $team instanceof Team && ($this->user()?->can('manageMembers', $team) ?? false);
    }

    public function rules(): array
    {
        return ['leader_staff_id' => ['nullable', 'uuid', Rule::exists(Staff::class, 'id')->where('is_active', true)->whereNull('deleted_at')]];
    }

    public function messages(): array
    {
        return ['leader_staff_id.exists' => 'Ketua tidak aktif atau tidak ditemukan.', 'leader_staff_id.uuid' => 'Ketua tidak valid.'];
    }
}
