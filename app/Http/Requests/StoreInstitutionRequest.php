<?php

namespace App\Http\Requests;

use App\Models\Institution;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreInstitutionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || trim($value) === '') {
                        $fail('Nama instansi wajib diisi dan tidak boleh hanya berisi spasi.');

                        return;
                    }

                    $normalized = Institution::normalize($value);
                    if (Institution::where('normalized_name', $normalized)->exists()) {
                        $fail('Nama instansi sudah terdaftar.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama instansi wajib diisi.',
            'name.string' => 'Nama instansi harus berupa teks.',
            'name.max' => 'Nama instansi maksimal 255 karakter.',
        ];
    }
}
