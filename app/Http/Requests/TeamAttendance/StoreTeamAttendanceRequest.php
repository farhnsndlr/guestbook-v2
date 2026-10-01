<?php

namespace App\Http\Requests\TeamAttendance;

use App\Models\TeamAttendance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTeamAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', TeamAttendance::class);
    }

    public function rules(): array
    {
        return [
            'team_id' => ['sometimes', 'required_without:team_ids', 'uuid', Rule::exists('teams', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'team_ids' => ['sometimes', 'required_without:team_id', 'array', 'min:1'],
            'team_ids.*' => ['uuid', 'distinct', Rule::exists('teams', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'attendance_date' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(['present', 'absent'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
