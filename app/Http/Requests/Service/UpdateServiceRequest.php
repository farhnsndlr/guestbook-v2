<?php

namespace App\Http\Requests\Service;

use App\Models\Service;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'default_duration_minutes.integer' => 'Durasi rencana janji temu harus berupa bilangan bulat.',
            'default_duration_minutes.min' => 'Durasi rencana janji temu minimal 1 menit.',
            'default_duration_minutes.max' => 'Durasi rencana janji temu maksimal 1440 menit.',
        ];
    }
}
