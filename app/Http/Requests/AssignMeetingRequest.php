<?php

namespace App\Http\Requests;

use App\Models\Appointment;
use App\Models\Visit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignMeetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $meeting = $this->route('visit') ?? $this->route('appointment');

        return ($meeting instanceof Visit || $meeting instanceof Appointment)
            && ($this->user()?->can('assign', $meeting) ?? false);
    }

    public function rules(): array
    {
        return [
            'team_id' => ['required', 'uuid', Rule::exists('teams', 'id')->where(fn ($query) => $query->where('is_active', true)->whereNull('deleted_at'))],
            'staff_id' => ['required', 'uuid', Rule::exists('staff', 'id')->where(fn ($query) => $query->where('is_active', true)->whereNull('deleted_at'))],
            'reason' => [
                'nullable',
                Rule::requiredIf(function (): bool {
                    $meeting = $this->route('visit') ?? $this->route('appointment');

                    return $meeting !== null && ($meeting->team_id !== null || $meeting->staff_id !== null)
                        && ($meeting->team_id !== $this->input('team_id') || $meeting->staff_id !== $this->input('staff_id'));
                }),
                'string',
                'max:500',
            ],
        ];
    }
}
