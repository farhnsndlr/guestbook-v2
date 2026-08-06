<?php

namespace Database\Seeders;

use App\Models\Team;
use Illuminate\Database\Seeder;

class TeamSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Team::firstOrCreate(
            ['code' => 'TMPT'],
            [
                'name' => 'Tim Kerja Pendidikan Tinggi',
                'description' => 'Tim Kerja yang menangani layanan pendidikan tinggi',
                'is_active' => true,
            ],
        );
    }
}
