<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ProductionSeeder extends Seeder
{
    /**
     * Run the production database seeds.
     *
     * In production, this seeder only configures RBAC foundational structures,
     * base positions, and leadership services. It safely provisions or verifies
     * the initial administrator without overwriting existing roles or passwords.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            RolePermissionSeeder::class,
            PositionSeeder::class,
            TeamSeeder::class,
            ServiceSeeder::class,
            LeadershipServiceSeeder::class,
        ]);

        $this->seedInitialAdministrator();
    }

    /**
     * Ensure the initial administrator account exists safely.
     */
    protected function seedInitialAdministrator(): void
    {
        $email = env('INITIAL_ADMIN_EMAIL', 'admin@ditdaya.kemdiktisaintek.go.id');
        $name = env('INITIAL_ADMIN_NAME', 'Administrator Ditdaya');
        $password = env('INITIAL_ADMIN_PASSWORD', 'admin123');

        $user = User::where('email', $email)->first();

        if (! $user) {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'email_verified_at' => now(),
            ]);

            $user->assignRole(RoleName::ADMINISTRATOR->value);

            return;
        }

        // If the user exists and does not already have the Administrator role, assign it without resetting other roles
        if (! $user->hasRole(RoleName::ADMINISTRATOR->value)) {
            $user->assignRole(RoleName::ADMINISTRATOR->value);
        }
    }
}
