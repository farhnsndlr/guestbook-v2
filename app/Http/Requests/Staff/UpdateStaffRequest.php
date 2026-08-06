<?php

namespace App\Http\Requests\Staff;

use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStaffRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var Staff|null $staff */
        $staff = $this->route('staff');

        return $staff !== null && ($this->user()?->can('update', $staff) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        /** @var Staff|null $staff */
        $staff = $this->route('staff');
        $id = $staff?->id;

        return [
            'work_unit_id' => [
                'required',
                'string',
                'exists:work_units,id',
            ],
            'team_id' => [
                'required',
                'string',
                'exists:teams,id',
            ],
            'position_id' => [
                'nullable',
                'string',
                'exists:positions,id',
            ],
            'employee_number' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique(Staff::class, 'employee_number')->ignore($id)->whereNotNull('employee_number'),
            ],
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique(Staff::class, 'email')->ignore($id),
            ],
            'phone' => [
                'nullable',
                'string',
                'max:20',
            ],
            'is_active' => [
                'boolean',
            ],
        ];
    }
}
