<?php

namespace App\Http\Requests;

use App\Enums\RoleName;
use Illuminate\Foundation\Http\FormRequest;

class StoreHistoryClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(RoleName::REGISTERED_VISITOR->value) === true
            && $this->user()?->hasVerifiedEmail() === true;
    }

    public function rules(): array
    {
        return [
            'visit_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'service_id' => ['required', 'uuid', 'exists:services,id'],
            'queue_reference' => ['nullable', 'string', 'max:32', 'regex:/^[AB]-?\d+$/i'],
            'visitor_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'visit_id' => ['prohibited'],
            'appointment_id' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'queue_reference' => filled($this->queue_reference)
                ? strtoupper(str_replace(' ', '', (string) $this->queue_reference))
                : null,
        ]);
    }
}
