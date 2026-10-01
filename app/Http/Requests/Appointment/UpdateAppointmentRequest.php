<?php

namespace App\Http\Requests\Appointment;

use App\Models\Appointment;
use App\Rules\AppointmentScheduleDay;
use App\Rules\NotDuringBreakTime;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAppointmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var Appointment|null $appointment */
        $appointment = $this->route('appointment');

        if ($appointment === null) {
            return false;
        }

        // Registered Visitors may only edit their own Pending appointment
        // (policy-level guard, mirrored here for defense in depth).
        if ($this->user()?->hasRole('Registered Visitor')) {
            return $appointment->visitor->user_id === $this->user()->id
                && $appointment->status === 'Pending';
        }

        return $this->user()?->can('update', $appointment) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        return [
            'staff_id' => $this->user()?->hasRole('Registered Visitor')
                ? ['prohibited']
                : ['required', 'string', 'exists:staff,id'],
            'pegawai_id' => ['prohibited'],
            'team_id' => ['prohibited'],
            'service_id' => [
                'required',
                'string',
                'exists:services,id',
            ],
            'scheduled_at' => [
                'required',
                'date',
                'after:now',
                new AppointmentScheduleDay,
                new NotDuringBreakTime,
            ],
            'purpose' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'description' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ];
    }
}
