<?php

namespace App\Http\Requests;

use App\Models\Appointment;
use App\Models\Visit;
use Illuminate\Foundation\Http\FormRequest;

class UnassignMeetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $meeting = $this->route('visit') ?? $this->route('appointment');

        return ($meeting instanceof Visit || $meeting instanceof Appointment)
            && ($this->user()?->can('assign', $meeting) ?? false);
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }
}
