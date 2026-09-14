<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewHistoryClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('review', $this->route('historyClaim')) ?? false;
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'record_type' => ['nullable', 'required_if:decision,approve', Rule::in(['visit', 'appointment'])],
            'record_id' => ['nullable', 'required_if:decision,approve', 'uuid'],
            'reason' => ['required', 'string', 'max:1000'],
            'user_id' => ['prohibited'],
        ];
    }
}
