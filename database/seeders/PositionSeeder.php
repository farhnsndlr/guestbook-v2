<?php

namespace Database\Seeders;

use App\Models\Position;
use Illuminate\Database\Seeder;

class PositionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Position::firstOrCreate(
            ['code' => 'KEPALA'],
            [
                'name' => 'Kepala Bagian',
                'description' => 'Kepala Bagian / Pimpinan Unit Kerja',
                'is_active' => true,
            ],
        );
    }
}
