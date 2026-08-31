<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\RoleName;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make(
            $input,
            [
                ...$this->profileRules(),
                'phone' => ['nullable', 'string', 'max:20'],
                'password' => $this->passwordRules(),
            ],
            [
                'name.required' => 'Nama lengkap wajib diisi.',
                'name.string' => 'Nama lengkap harus berupa teks.',
                'name.max' => 'Nama lengkap maksimal 255 karakter.',
                'email.required' => 'Alamat email wajib diisi.',
                'email.email' => 'Format alamat email tidak valid.',
                'email.max' => 'Alamat email maksimal 255 karakter.',
                'email.unique' => 'Alamat email sudah terdaftar.',
                'phone.max' => 'Nomor telepon maksimal 20 karakter.',
                'password.required' => 'Kata sandi wajib diisi.',
                'password.confirmed' => 'Konfirmasi kata sandi tidak sesuai.',
                'password.min' => 'Kata sandi minimal :min karakter.',
            ],
            [
                'name' => 'nama lengkap',
                'email' => 'alamat email',
                'phone' => 'nomor telepon',
                'password' => 'kata sandi',
            ]
        )->validate();

        return DB::transaction(function () use ($input) {
            $name = $input['name'] ?? $input['full_name'] ?? '';
            $phone = $input['phone'] ?? $input['telepon'] ?? '';

            $user = User::create([
                'name' => $name,
                'email' => $input['email'],
                'password' => $input['password'],
            ]);

            $user->assignRole(RoleName::REGISTERED_VISITOR->value);

            // Automatically establish 1-to-1 Visitor relationship for registered user
            Visitor::create([
                'user_id' => $user->id,
                'name' => $name,
                'email' => $input['email'],
                'phone' => $phone ?: '-',
                'is_active' => true,
            ]);

            return $user;
        });
    }
}
