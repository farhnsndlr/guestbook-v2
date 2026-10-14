<?php

namespace App\Http\Requests\Service;

use App\Enums\ServiceWorkflowType;
use App\Models\Service;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateServiceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var Service|null $service */
        $service = $this->route('service');

        return $service !== null && ($this->user()?->can('update', $service) ?? false);
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('queue_prefix') && is_string($this->queue_prefix)) {
            $this->merge([
                'queue_prefix' => strtoupper(trim($this->queue_prefix)),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        /** @var Service|null $service */
        $service = $this->route('service');
        $id = $service?->id;

        return [
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique(Service::class, 'code')->ignore($id),
            ],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique(Service::class, 'name')->ignore($id),
            ],
            'queue_prefix' => [
                'nullable',
                'string',
                'regex:/^[A-Z]{1,3}$/',
                Rule::unique(Service::class, 'queue_prefix')->ignore($id),
            ],
            'workflow_type' => [
                'nullable',
                new Enum(ServiceWorkflowType::class),
            ],
            'description' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'default_duration_minutes' => [
                'nullable',
                'integer',
                'min:1',
                'max:1440',
            ],
            'is_active' => [
                'boolean',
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
            'code.required' => 'Kode layanan wajib diisi.',
            'code.unique' => 'Kode layanan sudah digunakan.',
            'name.required' => 'Nama layanan wajib diisi.',
            'name.unique' => 'Nama layanan sudah digunakan.',
            'queue_prefix.regex' => 'Prefix tiket antrean harus berupa 1-3 huruf kapital (A-Z) tanpa angka/simbol.',
            'queue_prefix.unique' => 'Prefix tiket antrean sudah digunakan oleh layanan lain.',
            'default_duration_minutes.integer' => 'Durasi rencana janji temu harus berupa bilangan bulat.',
            'default_duration_minutes.min' => 'Durasi rencana janji temu minimal 1 menit.',
            'default_duration_minutes.max' => 'Durasi rencana janji temu maksimal 1440 menit.',
        ];
    }
}
