<?php

namespace App\Http\Requests\Team;

use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTeamRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);

        $leaderId = $this->input('leader_staff_id');
        if (filled($leaderId)) {
            $staffIds = $this->input('staff_ids', []);
            if (is_array($staffIds) && ! in_array($leaderId, $staffIds, true)) {
                $staffIds[] = $leaderId;
                $this->merge(['staff_ids' => $staffIds]);
            }
        }
    }

    public function authorize(): bool
    {
        $team = $this->route('team');

        return $team instanceof Team && ($this->user()?->can('update', $team) ?? false);
    }

    public function rules(): array
    {
        /** @var Team $team */
        $team = $this->route('team');

        return [
            'code' => ['required', 'string', 'max:255', Rule::unique(Team::class, 'code')->ignore($team)],
            'name' => ['required', 'string', 'max:255', Rule::unique(Team::class, 'name')->ignore($team)],
            'description' => ['nullable', 'string'],
            'is_active' => ['required', 'boolean'],
            'staff_ids' => ['present', 'array'],
            'staff_ids.*' => ['uuid', 'distinct', Rule::exists(Staff::class, 'id')->where('is_active', true)->whereNull('deleted_at')],
            'leader_staff_id' => ['nullable', 'uuid', Rule::exists(Staff::class, 'id')->where('is_active', true)->whereNull('deleted_at')],
            'service_ids' => ['present', 'array'],
            'service_ids.*' => ['uuid', 'distinct', Rule::exists(Service::class, 'id')->where('is_active', true)->whereNull('deleted_at')],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->filled('leader_staff_id') && ! in_array($this->input('leader_staff_id'), $this->input('staff_ids', []), true)) {
                $validator->errors()->add('leader_staff_id', 'Ketua harus dipilih dari anggota aktif Tim Kerja.');
            }
        }];
    }

    public function messages(): array
    {
        return (new StoreTeamRequest)->messages();
    }

    public function attributes(): array
    {
        return (new StoreTeamRequest)->attributes();
    }
}
