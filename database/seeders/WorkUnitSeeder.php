<?php

namespace Database\Seeders;

use App\Models\WorkUnit;
use Illuminate\Database\Seeder;

class WorkUnitSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        WorkUnit::firstOrCreate(
            ['code' => 'DITDAYA'],
            [
                'name' => 'Direktorat Sumber Daya',
                'description' => 'Direktorat Sumber Daya - Kementerian Pendidikan Tinggi, Sains, dan Teknologi',
                'is_active' => true,
            ],
        );
    }
}
