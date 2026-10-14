<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DevelopmentSeeder extends Seeder
{
    /**
     * Run development / staging seeds.
     *
     * Calls ProductionSeeder for foundational permissions, roles, and initial admin,
     * then seeds demo teams, positions, services, staff, visitors, appointments, and visits.
     */
    public function run(): void
    {
        $this->call([
            ProductionSeeder::class,
            TeamSeeder::class,
            ServiceSeeder::class,
            StaffSeeder::class,
            VisitorSeeder::class,
        ]);

        $this->seedDevelopmentAccounts();

        $this->call([
            AppointmentSeeder::class,
            VisitSeeder::class,
            FeedbackSeeder::class,
        ]);
    }

    /**
     * Seed non-destructive development demo accounts.
     * Preserves existing roles and passwords if user already exists.
     */
    protected function seedDevelopmentAccounts(): void
    {
        // 1. Front Office Demo Account
        $frontOffice = User::firstOrCreate(
            ['email' => 'frontoffice@ditdaya.kemdiktisaintek.go.id'],
            [
                'name' => 'Front Office Ditdaya',
                'password' => Hash::make('frontoffice123'),
                'email_verified_at' => now(),
            ],
        );
        if ($frontOffice->wasRecentlyCreated) {
            $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);
        }

        // 2. Staff Demo Accounts
        $staffRecords = Staff::whereNotNull('email')->orderBy('email')->get();
        foreach ($staffRecords as $index => $staff) {
            $email = 'pegawai'.($index + 1).'@ditdaya.kemdiktisaintek.go.id';

            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $staff->name,
                    'password' => Hash::make('pegawai123'),
                    'email_verified_at' => now(),
                ],
            );

            if ($user->wasRecentlyCreated) {
                // pegawai7 is traditionally seeded as Leadership Secretary in tests & demo workflows
                if ($index === 6) {
                    $user->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
                } else {
                    $user->assignRole(RoleName::STAFF->value);
                }
            }

            if ($staff->user_id === null) {
                $staff->update(['user_id' => $user->id]);
            }

            // Ensure Leadership Secretary (pegawai7) has role and is linked to Team SEKPRI
            if ($index === 6 && ! $user->hasRole(RoleName::LEADERSHIP_SECRETARY->value)) {
                $user->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
            }

            if ($user->hasRole(RoleName::LEADERSHIP_SECRETARY->value)) {
                $sekpriTeam = Team::where('code', 'SEKPRI')->first();
                if ($sekpriTeam && ! $staff->teams()->whereKey($sekpriTeam->id)->exists()) {
                    $staff->teams()->attach($sekpriTeam->id, [
                        'id' => (string) Str::uuid(),
                        'is_active' => true,
                        'is_leader' => false,
                        'joined_at' => now(),
                    ]);
                }
            }
        }

        // 3. Registered Visitor Demo Account
        $farhan = Visitor::where('email', 'pengunjung@ditdaya.kemdiktisaintek.go.id')->first();
        $visitorUser = User::firstOrCreate(
            ['email' => 'pengunjung@ditdaya.kemdiktisaintek.go.id'],
            [
                'name' => 'Farhan',
                'password' => Hash::make('pengunjung123'),
                'email_verified_at' => now(),
            ],
        );

        if ($visitorUser->wasRecentlyCreated) {
            $visitorUser->assignRole(RoleName::REGISTERED_VISITOR->value);
        }

        if ($farhan && $farhan->user_id === null) {
            $farhan->update(['user_id' => $visitorUser->id]);
        }
    }
}
