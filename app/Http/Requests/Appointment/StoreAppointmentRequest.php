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

class StoreAppointmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', Appointment::class) ?? false;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Auto-resolve visitor_id for Registered Visitors from the authenticated
        // user's own Visitor relationship. Any visitor_id submitted by the
        // browser is overwritten here, so a malicious user cannot target
        // another visitor's record.
        if ($this->user()?->hasRole('Registered Visitor')) {
            $visitor = $this->user()->visitor;
            // An RV without a linked Visitor profile cannot create an
            // appointment targeting anyone. Abort here so the generic rules
            // below never fall through to a caller-supplied visitor_id.
            abort_unless($visitor !== null, 403);
            $this->merge(['visitor_id' => $visitor->id]);
        }
    }

    /**
     * Customize the after-validation hook to block incomplete profiles.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            $user = $this->user();

            if ($user?->hasRole('Registered Visitor')) {
                $visitor = $user->visitor;
                if (! $visitor || ! $visitor->isProfileComplete()) {
                    $validator->errors()->add('visitor_id', 'Lengkapi data diri Anda terlebih dahulu sebelum mengajukan janji temu.');
                }
            }

            $serviceId = $this->input('service_id');
            if ($serviceId) {
                $service = Service::find($serviceId);
                if (! $service || ! $service->is_active) {
                    $validator->errors()->add('service_id', 'Layanan yang dipilih tidak aktif.');
                }
            }

            $scheduledAt = $this->input('scheduled_at');
            $visitorId = $this->input('visitor_id');
            $staffId = $this->input('staff_id');

            if ($scheduledAt && ! $validator->errors()->has('scheduled_at')) {
                $availability = app(AppointmentAvailabilityService::class);
                $check = $availability->isScheduleAllowed($scheduledAt);
                if (! $check['allowed']) {
                    $validator->errors()->add('scheduled_at', $check['reason']);
                } elseif ($visitorId && $availability->hasConflict($visitorId, $scheduledAt, $staffId)) {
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
        $isRegisteredVisitor = $this->user()?->hasRole('Registered Visitor') ?? false;
        $serviceId = $this->input('service_id');
        $isLeadershipService = $serviceId ? (Service::find($serviceId)?->isLeadershipCorrespondence() ?? false) : false;

        return [
            'visitor_id' => [
                $isRegisteredVisitor ? 'nullable' : 'required',
                'string',
                'exists:visitors,id',
            ],
            'staff_id' => $isRegisteredVisitor
                ? ['prohibited']
                : [$isLeadershipService ? 'nullable' : 'required', 'string', 'exists:staff,id'],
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
            'letter' => [
                'required',
                'file',
                'mimes:pdf',
                'max:10240',
            ],
        ];
    }
}
