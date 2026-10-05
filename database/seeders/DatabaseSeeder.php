<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Dependency order: Permissions → Roles → Teams → Positions → Services
     * → Staff → Visitors → Users (accounts mapped onto seeded staff/visitor)
     * → Appointments → Visits → Feedback.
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
            LeadershipServiceSeeder::class,
            StaffSeeder::class,
            VisitorSeeder::class,
        ]);

        $this->seedAccounts();

        $this->call([
            AppointmentSeeder::class,
            VisitSeeder::class,
            FeedbackSeeder::class,
        ]);
    }

    /**
     * Create the demo accounts. Each Staff account is linked to the Staff
     * record seeded by StaffSeeder (matched by email); the Registered Visitor
     * account is linked to the Farhan Visitor record seeded by VisitorSeeder.
     * Idempotent via updateOrCreate on email.
     */
    private function seedAccounts(): void
    {
        $admin = User::updateOrCreate(
            ['email' => 'admin@ditdaya.kemdiktisaintek.go.id'],
            [
                'name' => 'Administrator Ditdaya',
                'password' => Hash::make('admin123'),
                'email_verified_at' => now(),
            ],
        );
        $admin->syncRoles(RoleName::ADMINISTRATOR->value);

        $frontOffice = User::updateOrCreate(
            ['email' => 'frontoffice@ditdaya.kemdiktisaintek.go.id'],
            [
                'name' => 'Front Office Ditdaya',
                'password' => Hash::make('frontoffice123'),
                'email_verified_at' => now(),
            ],
        );
        $frontOffice->syncRoles(RoleName::FRONT_OFFICE->value);

        // One account per seeded Staff record, matched by email so every demo
        // Staff account is genuinely linked to a distinct Staff profile.
        $staffRecords = Staff::whereNotNull('email')->orderBy('email')->get();

        foreach ($staffRecords as $index => $staff) {
            $email = 'pegawai'.($index + 1).'@ditdaya.kemdiktisaintek.go.id';

            $user = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $staff->name,
                    'password' => Hash::make('pegawai123'),
                    'email_verified_at' => now(),
                ],
            );
            $user->syncRoles(RoleName::STAFF->value);
            $staff->update(['user_id' => $user->id]);
        }

        // Registered Visitor linked to the Farhan Visitor profile.
        $farhan = Visitor::where('email', 'pengunjung@ditdaya.kemdiktisaintek.go.id')->first();

        $visitorUser = User::updateOrCreate(
            ['email' => 'pengunjung@ditdaya.kemdiktisaintek.go.id'],
            [
                'name' => 'Farhan',
                'password' => Hash::make('pengunjung123'),
                'email_verified_at' => now(),
            ],
        );
        $visitorUser->syncRoles(RoleName::REGISTERED_VISITOR->value);

        if ($farhan) {
            $farhan->update(['user_id' => $visitorUser->id]);
        }
    }
}
