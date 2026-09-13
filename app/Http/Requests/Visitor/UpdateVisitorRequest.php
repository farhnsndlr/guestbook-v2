<?php

namespace App\Http\Requests\Visitor;

use App\Enums\IdentificationType;
use App\Models\Visitor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateVisitorRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var Visitor|null $visitor */
        $visitor = $this->route('visitor');

        return $visitor !== null && ($this->user()?->can('update', $visitor) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        /** @var Visitor|null $visitor */
        $visitor = $this->route('visitor');
        $id = $visitor?->id;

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
                'required',
                'email',
                'max:255',
            ],
            'address' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'institution_name' => [
                'nullable',
                'string',
                'max:255',
            ],
            'identification_type' => [
                'nullable',
                'string',
                Rule::in(IdentificationType::values()),
            ],
            'identification_number' => [
                'nullable',
                'string',
                'digits:16',
                Rule::unique(Visitor::class, 'identification_number')->ignore($id)->whereNotNull('identification_number'),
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
            'name.required' => 'Nama wajib diisi.',
            'name.string' => 'Nama harus berupa teks.',
            'name.max' => 'Nama tidak boleh lebih dari 255 karakter.',
            'gender.string' => 'Jenis kelamin harus berupa teks.',
            'gender.in' => 'Jenis kelamin yang dipilih tidak valid.',
            'phone.required' => 'Nomor telepon wajib diisi.',
            'phone.string' => 'Nomor telepon harus berupa teks.',
            'phone.max' => 'Nomor telepon tidak boleh lebih dari 20 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.max' => 'Email tidak boleh lebih dari 255 karakter.',
            'address.string' => 'Alamat harus berupa teks.',
            'address.max' => 'Alamat tidak boleh lebih dari 1000 karakter.',
            'institution_name.string' => 'Instansi harus berupa teks.',
            'institution_name.max' => 'Instansi tidak boleh lebih dari 255 karakter.',
            'identification_type.string' => 'Tipe identitas harus berupa teks.',
            'identification_type.in' => 'Tipe identitas yang dipilih tidak valid.',
            'identification_number.string' => 'Nomor identitas harus berupa teks.',
            'identification_number.digits' => 'Nomor identitas harus terdiri dari 16 digit.',
            'identification_number.unique' => 'Nomor identitas ini sudah terdaftar.',
            'is_active.boolean' => 'Status aktif tidak valid.',
        ];
    }
}
