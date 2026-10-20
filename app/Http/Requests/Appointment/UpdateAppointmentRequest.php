<?php

namespace App\Http\Requests\Appointment;

use App\Models\Appointment;
use App\Models\Service;
use App\Rules\AppointmentScheduleDay;
use App\Rules\NotDuringBreakTime;
use App\Services\AppointmentAvailabilityService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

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
     * Customize the after-validation hook.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            /** @var Appointment|null $appointment */
            $appointment = $this->route('appointment');
            $scheduledAt = $this->input('scheduled_at');
            $visitorId = $appointment?->visitor_id;
            $staffId = $this->input('staff_id', $appointment?->staff_id);

            $serviceId = $this->input('service_id');
            if ($serviceId) {
                $service = Service::find($serviceId);
                if (! $service || ! $service->is_active) {
                    $validator->errors()->add('service_id', 'Layanan yang dipilih tidak aktif.');
                }
            }

            if ($scheduledAt && ! $validator->errors()->has('scheduled_at')) {
                $availability = app(AppointmentAvailabilityService::class);
                $check = $availability->isScheduleAllowed($scheduledAt);
                if (! $check['allowed']) {
                    $validator->errors()->add('scheduled_at', $check['reason']);
                } elseif ($visitorId && $availability->hasConflict($visitorId, $scheduledAt, $staffId, $appointment?->id)) {
                    $validator->errors()->add('scheduled_at', 'Waktu pertemuan yang dipilih bertabrakan dengan jadwal janji temu lain.');
                }
            }
        });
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
                : ['sometimes', 'nullable', 'string', 'exists:staff,id'],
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
