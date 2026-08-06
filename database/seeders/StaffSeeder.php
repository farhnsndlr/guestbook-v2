<?php

namespace Database\Seeders;

use App\Models\Position;
use App\Models\Staff;
use App\Models\Team;
use Illuminate\Database\Seeder;

class StaffSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Creates minimal placeholder staff records for development.
     * Legacy staff data is unavailable — these are clearly labelled
     * as development placeholders.
     */
    public function run(): void
    {
        $team = Team::where('code', 'TMPT')->first();
        $position = Position::where('code', 'KEPALA')->first();

        if (! $team) {
            return;
        }

        Staff::firstOrCreate(
            ['email' => 'pegawai.dev@ditdaya.kemdiktisaintek.go.id'],
            [
                'team_id' => $team->id,
                'position_id' => $position?->id,
                'user_id' => null,
                'employee_number' => 'NIP-DEV-00001',
                'name' => '[DEV] Pegawai Contoh',
                'phone' => '081234567890',
                'is_active' => true,
            ],
        );
    }
}
