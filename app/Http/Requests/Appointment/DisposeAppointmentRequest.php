<?php

namespace App\Http\Requests\Appointment;

use App\Models\Appointment;
use App\Models\Staff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DisposeAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Appointment $appointment */
        $appointment = $this->route('appointment');

        return $this->user()?->can('dispose', $appointment) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Appointment $appointment */
        $appointment = $this->route('appointment');

        return [
            'target_staff_id' => [
                'required',
                'uuid',
                Rule::exists('staff', 'id')->where(fn ($query) => $query->where('is_active', true)->whereNull('deleted_at')),
                Rule::notIn([$this->user()?->staff?->id]),
                function (string $attribute, mixed $value, \Closure $fail) use ($appointment): void {
                    $canHandleService = Staff::active()
                        ->whereKey($value)
                        ->whereHas('services', fn ($query) => $query->whereKey($appointment->service_id))
                        ->exists();

                    if (! $canHandleService) {
                        $fail('Pegawai tujuan tidak menangani layanan janji temu ini.');
                    }
                },
            ],
            'disposition_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'target_staff_id.required' => 'Pegawai tujuan wajib dipilih.',
            'target_staff_id.exists' => 'Pegawai tujuan tidak valid atau tidak aktif.',
            'target_staff_id.not_in' => 'Janji temu tidak dapat didisposisikan kepada diri sendiri.',
            'disposition_note.max' => 'Catatan disposisi maksimal 1000 karakter.',
        ];
    }
}
