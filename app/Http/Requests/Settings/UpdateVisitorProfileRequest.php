<?php

namespace App\Http\Requests\Settings;

use App\Enums\IdentificationType;
use App\Models\Visitor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateVisitorProfileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole('Registered Visitor') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        /** @var Visitor|null $visitor */
        $visitor = $this->user()?->visitor;

        return [
            'email' => ['required', 'email', 'max:255'],
            'gender' => [
                'required',
                'string',
                'in:L,P',
            ],
            'phone' => [
                'required',
                'string',
                'max:20',
            ],
            'identification_type' => [
                'required',
                'string',
                Rule::in(IdentificationType::values()),
            ],
            'identification_number' => [
                'required',
                'string',
                'digits:16',
                Rule::unique(Visitor::class, 'identification_number')
                    ->ignore($visitor?->id)
                    ->whereNotNull('identification_number'),
            ],
            'institution_name' => [
                'required',
                'string',
                'max:255',
            ],
            'address' => [
                'required',
                'string',
                'max:1000',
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
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.max' => 'Email tidak boleh lebih dari 255 karakter.',
            'gender.required' => 'Jenis kelamin wajib dipilih.',
            'gender.in' => 'Jenis kelamin yang dipilih tidak valid.',
            'phone.required' => 'Nomor telepon wajib diisi.',
            'phone.max' => 'Nomor telepon tidak boleh lebih dari 20 karakter.',
            'identification_type.required' => 'Jenis identitas wajib dipilih.',
            'identification_type.in' => 'Jenis identitas yang dipilih tidak valid.',
            'identification_number.required' => 'Nomor identitas wajib diisi.',
            'identification_number.digits' => 'Nomor identitas harus terdiri dari 16 digit.',
            'identification_number.unique' => 'Nomor identitas ini sudah terdaftar.',
            'institution_name.required' => 'Nama instansi wajib diisi.',
            'institution_name.max' => 'Nama instansi tidak boleh lebih dari 255 karakter.',
            'address.required' => 'Alamat tinggal wajib diisi.',
            'address.max' => 'Alamat tinggal tidak boleh lebih dari 1000 karakter.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'email' => 'email',
            'gender' => 'jenis kelamin',
            'phone' => 'nomor telepon',
            'identification_type' => 'jenis identitas',
            'identification_number' => 'nomor identitas',
            'institution_name' => 'nama instansi',
            'address' => 'alamat tinggal',
        ];
    }
}
