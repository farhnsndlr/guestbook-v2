<?php

namespace App\Http\Requests;

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Visit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(RoleName::REGISTERED_VISITOR->value) === true
            || ($this->user()?->can('viewAny', Visit::class) === true
                && $this->user()?->can('viewAny', Appointment::class) === true);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(['visit', 'appointment'])],
            'service_id' => ['nullable', 'uuid', 'exists:services,id'],
            'staff_id' => ['nullable', 'uuid', 'exists:staff,id'],
            'period' => ['nullable', Rule::in(['today', '7_days', 'this_month', 'this_year', 'custom', 'all'])],
            'start_date' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'required_if:period,custom', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'sort_direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', Rule::in([10, 20, 25])],
            'page' => ['nullable', 'integer', 'min:1'],
            'user_id' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return ['end_date.after_or_equal' => 'Tanggal mulai tidak boleh setelah tanggal akhir.'];
    }
}
