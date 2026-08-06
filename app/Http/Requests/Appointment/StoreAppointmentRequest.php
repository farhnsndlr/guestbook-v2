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
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        return [
            'visitor_id' => [
                'required',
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
        ];
    }
}
