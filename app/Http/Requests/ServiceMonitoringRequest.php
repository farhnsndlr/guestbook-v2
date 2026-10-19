<?php

namespace App\Http\Requests;

use App\Enums\AppointmentStatus;
use App\Enums\RoleName;
use App\Enums\VisitStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceMonitoringRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null
            && ! $this->user()->hasRole(RoleName::REGISTERED_VISITOR->value)
            && $this->user()->can('monitoring.view');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'start_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:end_date'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'service_id' => ['nullable', 'uuid', Rule::exists('services', 'id')->whereNull('deleted_at')],
            'team_id' => in_array($this->input('team_id'), ['unassigned', 'legacy'], true)
                ? ['nullable', Rule::in(['unassigned', 'legacy'])]
                : ['nullable', 'uuid', Rule::exists('teams', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'issued_team_id' => ['nullable', 'uuid', Rule::exists('teams', 'id')],
            'activity_type' => ['nullable', Rule::in(['visit', 'appointment'])],
            'status' => ['nullable', 'string', Rule::in(array_unique([...array_column(VisitStatus::cases(), 'value'), ...array_column(AppointmentStatus::cases(), 'value')]))],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['activity_desc', 'activity_asc', 'rating_desc', 'rating_asc', 'name_asc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'return_to' => ['nullable', 'string', 'max:2048'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'start_date.before_or_equal' => 'Tanggal mulai tidak boleh setelah tanggal selesai.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ];
    }
}
