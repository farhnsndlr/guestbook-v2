<?php

namespace App\Http\Requests\Visitor;

use App\Enums\IdentificationType;
use App\Models\Visitor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVisitorRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', Visitor::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'gender' => [
                'nullable',
                'string',
                'in:L,P',
            ],
            'phone' => [
                'required',
                'string',
                'max:20',
            ],
            'email' => [
                'nullable',
                'email',
                'max:255',
            ],
            'address' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'identification_type' => [
                'nullable',
                'string',
                Rule::in(IdentificationType::values()),
            ],
            'identification_number' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique(Visitor::class, 'identification_number')->whereNotNull('identification_number'),
            ],
            'is_active' => [
                'boolean',
            ],
        ];
    }
}
