<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendVisitorEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'min:3', 'max:200'],
            'message' => ['required', 'string', 'min:3', 'max:5000'],
            'context_type' => ['nullable', Rule::in(['visit', 'appointment'])],
            'context_id' => ['nullable', 'required_with:context_type', 'uuid'],
            'email' => ['prohibited'],
            'recipient' => ['prohibited'],
            'staff_id' => ['prohibited'],
            'user_id' => ['prohibited'],
        ];
    }
}
