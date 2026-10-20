<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateServiceOwnershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('services.ownership.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('handler_team_ids') && $this->has('supporting_team_ids')) {
            $this->merge(['handler_team_ids' => $this->input('supporting_team_ids')]);
        }
    }

    public function rules(): array
    {
        return [
            'team_id' => [
                'required',
                'uuid',
                Rule::exists('teams', 'id')->where(fn ($query) => $query->where('is_active', true)->whereNull('deleted_at')),
            ],
            'handler_team_ids' => [
                'sometimes',
                'array',
                'min:1',
            ],
            'handler_team_ids.*' => [
                'required',
                'uuid',
                'distinct',
                Rule::exists('teams', 'id')->where(fn ($query) => $query->where('is_active', true)->whereNull('deleted_at')),
            ],
            'staff_ids' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'team_id.required' => 'Unit kerja penanggung jawab wajib dipilih.',
            'team_id.exists' => 'Unit kerja penanggung jawab tidak valid atau tidak aktif.',
            'handler_team_ids.min' => 'Minimal satu tim pengampu layanan wajib dipilih.',
            'handler_team_ids.*.required' => 'Tim pengampu tidak valid.',
            'handler_team_ids.*.uuid' => 'Format ID tim pengampu tidak valid.',
            'handler_team_ids.*.distinct' => 'Terdapat duplikasi pada tim pengampu yang dipilih.',
            'handler_team_ids.*.exists' => 'Satu atau lebih tim pengampu tidak valid atau tidak aktif.',
            'staff_ids.*.exists' => 'Satu atau lebih pegawai tidak valid atau tidak aktif.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $teamId = $this->input('team_id');
            $handlerTeamIds = $this->input('handler_team_ids');

            if ($teamId && is_array($handlerTeamIds) && ! in_array($teamId, $handlerTeamIds, true)) {
                $validator->errors()->add(
                    'handler_team_ids',
                    'Unit kerja penanggung jawab (owner) wajib termasuk dalam tim pengampu layanan.',
                );
            }
        });
    }
}
