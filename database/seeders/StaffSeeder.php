<?php

namespace Database\Seeders;

use App\Models\Position;
use App\Models\Staff;
use App\Models\Team;
use App\Models\WorkUnit;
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
        $ditdaya = WorkUnit::where('code', 'DITDAYA')->first();
        $team = Team::where('code', 'TMPT')->first();
        $position = Position::where('code', 'KEPALA')->first();

        if (! $ditdaya || ! $team) {
            return;
        }

        Staff::firstOrCreate(
            ['email' => 'pegawai.dev@ditdaya.kemdiktisaintek.go.id'],
            [
                'work_unit_id' => $ditdaya->id,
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
