<?php

namespace Database\Seeders;

use App\Models\Team;
use App\Models\WorkUnit;
use Illuminate\Database\Seeder;

class TeamSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $ditdaya = WorkUnit::where('code', 'DITDAYA')->first();

        if (! $ditdaya) {
            return;
        }

        Team::firstOrCreate(
            ['code' => 'TMPT'],
            [
                'work_unit_id' => $ditdaya->id,
                'name' => 'Tim Kerja Pendidikan Tinggi',
                'description' => 'Tim Kerja yang menangani layanan pendidikan tinggi',
                'is_active' => true,
            ],
        );
    }
}
