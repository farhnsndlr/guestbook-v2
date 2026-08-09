<?php

namespace App\Http\Requests\Appointment;

use App\Models\Appointment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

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
        // Auto-resolve visitor_id for Registered Visitors
        if ($this->user()?->hasRole('Registered Visitor')) {
            $visitor = $this->user()->visitor;
            if ($visitor) {
                $this->merge(['visitor_id' => $visitor->id]);
            }
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        return [
            'visitor_id' => [
                $this->user()?->hasRole('Registered Visitor') ? 'nullable' : 'required',
                'string',
                'exists:visitors,id',
            ],
            'staff_id' => [
                'required',
                'string',
                'exists:staff,id',
            ],
            'service_id' => [
                'required',
                'string',
                'exists:services,id',
            ],
            'scheduled_at' => [
                'required',
                'date',
                'after:now',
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
                'nullable',
                'file',
                'mimes:pdf',
                'max:10240',
            ],
        ];
    }
}
