<?php

namespace App\Http\Requests\Visit;

use App\Models\Visit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        $visit = $this->route('visit');
        return $visit !== null && ($this->user()?->can('update', $visit) ?? false);
    }

    public function rules(): array
    {
        return [
            'staff_id' => ['required', 'string', 'exists:staff,id'],
            'service_id' => ['required', 'string', 'exists:services,id'],
            'institution_name' => ['nullable', 'string', 'max:255'],
            'visitor_position' => ['nullable', 'string', 'max:255'],
            'institution_type' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
