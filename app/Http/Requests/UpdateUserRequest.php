<?php

namespace App\Http\Requests;

use App\Enums\RoleName;
use App\Models\Staff;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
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
        /** @var \App\Models\User $user */
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(RoleName::values())],
            'staff_id' => [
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
        ];
    }
}
