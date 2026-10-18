<?php

namespace App\Http\Requests\Staff;

use App\Enums\PermissionName;
use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AssignServiceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var Staff|null $staff */
        $staff = $this->route('staff');

        return $staff !== null && ($this->user()?->can(PermissionName::SERVICES_STAFF_MAP->value) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        return [
            'service_id' => [
                'required',
                'string',
                'exists:services,id',
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'service_id.exists' => 'Layanan tidak ditemukan.',
        ];
    }
}
