<?php

namespace App\Http\Requests\Visit;

use App\Models\Service;
use App\Models\Visit;
use App\Services\LeadershipServiceAvailabilityService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Visit::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'visitor_id' => ['required', 'string', 'exists:visitors,id'],
            'appointment_id' => ['nullable', 'string', 'exists:appointments,id'],
            'staff_id' => ['exclude_if:visit_source,Walk-in', 'required', 'string', 'exists:staff,id'],
            'team_id' => ['prohibited'],
            'assigned_by' => ['prohibited'],
            'assigned_at' => ['prohibited'],
            'service_id' => ['required', 'string', 'exists:services,id'],
            'visit_source' => ['required', 'string', 'in:Walk-in,Appointment'],
            'visit_date' => ['nullable', 'date_format:Y-m-d'],
            'institution_name' => ['nullable', 'string', 'max:255'],
            'visitor_position' => ['nullable', 'string', 'max:255'],
            'institution_type' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'letter' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return [
            'letter.required' => 'Surat tugas wajib dilampirkan.',
            'letter.file' => 'Surat tugas harus berupa file PDF.',
            'letter.mimes' => 'Surat tugas harus berformat PDF.',
            'letter.max' => 'Ukuran PDF maksimal 10 MB. Pilih file yang lebih kecil.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            $serviceId = $this->input('service_id');
            if ($serviceId && $this->input('visit_source') === 'Walk-in') {
                $service = Service::find($serviceId);
                if ($service && $service->isLeadershipCorrespondence()) {
                    if (! app(LeadershipServiceAvailabilityService::class)->isServiceActive($this->input('visit_date'))) {
                        $validator->errors()->add('service_id', 'Layanan Korespondensi Pimpinan belum dibuka hari ini.');
                    }
                }
            }
        });
    }
}
