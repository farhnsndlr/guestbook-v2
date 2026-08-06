<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            RolePermissionSeeder::class,
            TeamSeeder::class,
            PositionSeeder::class,
            ServiceSeeder::class,
            StaffSeeder::class,
            VisitorSeeder::class,
            AppointmentSeeder::class,
            VisitSeeder::class,
            FeedbackSeeder::class,
        ]);

        $admin = User::firstOrCreate(
            ['email' => 'admin@ditdaya.kemdiktisaintek.go.id'],
            [
                'name' => 'Administrator',
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        $admin->assignRole(RoleName::ADMINISTRATOR->value);
    }
}
