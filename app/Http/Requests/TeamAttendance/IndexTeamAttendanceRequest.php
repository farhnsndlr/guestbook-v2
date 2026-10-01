<?php

namespace App\Http\Requests\TeamAttendance;

use App\Models\TeamAttendance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexTeamAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can($this->routeIs('team-attendances.export') ? 'export' : 'viewAny', TeamAttendance::class);
    }

    public function rules(): array
    {
        return [
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:255'],
            'team_id' => ['nullable', 'uuid', Rule::exists('teams', 'id')],
            'service_id' => ['nullable', 'uuid', Rule::exists('services', 'id')],
            'status' => ['nullable', Rule::in(['present', 'absent', 'unrecorded'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
