<?php

namespace App\Http\Requests\WorkUnit;

use App\Models\WorkUnit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkUnitRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var WorkUnit|null $workUnit */
        $workUnit = $this->route('work_unit');

        return $workUnit !== null && ($this->user()?->can('update', $workUnit) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        /** @var WorkUnit|null $workUnit */
        $workUnit = $this->route('work_unit');
        $id = $workUnit?->id;

        return [
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique(WorkUnit::class, 'code')->ignore($id),
            ],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique(WorkUnit::class, 'name')->ignore($id),
            ],
            'description' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'is_active' => [
                'boolean',
            ],
        ];
    }
}
