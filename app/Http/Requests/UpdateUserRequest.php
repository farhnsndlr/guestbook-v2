<?php

namespace App\Http\Requests;

use App\Concerns\ProfileValidationRules;
use App\Enums\RoleName;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('user')) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|array<mixed>|string>>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->route('user');

        return [
            ...$this->profileRules($user->id),
            'role' => ['required', Rule::in(RoleName::values())],
            'staff_id' => [
                Rule::requiredIf(fn () => $this->input('role') === RoleName::STAFF->value && $user->staff === null && empty($this->input('position_id'))),
                'nullable',
                Rule::exists('staff', 'id'),
                function ($attribute, $value, $fail) use ($user) {
                    if ($value === null) {
                        return;
                    }

                    $staff = Staff::find($value);

                    if ($staff && $staff->user_id !== null && $staff->user_id !== $user->id) {
                        $fail('Profil pegawai ini sudah terhubung dengan akun lain.');
                    }
                },
            ],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'password_confirmation' => ['nullable', 'string'],
            // Ordinary personal fields on the linked profile (Staff/Visitor).
            'position_id' => [
                Rule::requiredIf(fn () => $this->input('role') === RoleName::STAFF->value && empty($this->input('staff_id'))),
                'nullable',
                'string',
                'exists:positions,id',
            ],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'institution_name' => ['nullable', 'string', 'max:255'],
            'gender' => ['nullable', Rule::in(['L', 'P'])],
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
            'password.confirmed' => 'Konfirmasi kata sandi tidak sesuai.',
            'password.min' => 'Kata sandi minimal :min karakter.',
            'position_id.required' => 'Jabatan wajib dipilih.',
            'position_id.required_if' => 'Jabatan wajib dipilih untuk akun Pegawai.',
            'position_id.exists' => 'Jabatan yang dipilih tidak valid.',
            'staff_id.required_if' => 'Pilih profil pegawai atau tentukan jabatan untuk akun Pegawai.',
        ];
    }
}
