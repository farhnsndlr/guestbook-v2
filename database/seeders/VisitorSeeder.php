<?php

namespace Database\Seeders;

use App\Models\Visitor;
use Illuminate\Database\Seeder;

class VisitorSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Creates minimal placeholder visitor records for development.
     */
    public function run(): void
    {
        Visitor::firstOrCreate(
            ['identification_number' => '3273012345678901'],
            [
                'name' => '[DEV] Budi Setiawan',
                'phone' => '081234567890',
                'email' => 'budi.setiawan@email.dev',
                'identification_type' => 'NIK',
                'is_active' => true,
            ],
        );

        Visitor::firstOrCreate(
            ['identification_number' => '9876543210987654'],
            [
                'name' => '[DEV] Siti Rahayu',
                'phone' => '082345678901',
                'email' => 'siti.rahayu@email.dev',
                'identification_type' => 'NIK',
                'is_active' => true,
            ],
        );
    }
}
