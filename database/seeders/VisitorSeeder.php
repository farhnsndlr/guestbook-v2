<?php

namespace Database\Seeders;

use App\Models\Visitor;
use Illuminate\Database\Seeder;

class VisitorSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Creates walk-in visitor records for development/demo plus the Farhan
     * visitor profile that the Registered Visitor demo account links to.
     * The Farhan record is the source of truth for the RV account mapping
     * in DatabaseSeeder.
     */
    public function run(): void
    {
        Visitor::firstOrCreate(
            ['identification_number' => '3273012345678901'],
            [
                'name' => 'Farhan',
                'gender' => 'L',
                'phone' => '081234567890',
                'email' => 'pengunjung@ditdaya.kemdiktisaintek.go.id',
                'institution_name' => 'Ditdaya',
                'identification_type' => 'NIK',
                'is_active' => true,
            ],
        );

        Visitor::firstOrCreate(
            ['identification_number' => '9876543210987654'],
            [
                'name' => 'Budi Setiawan',
                'gender' => 'L',
                'phone' => '082345678901',
                'email' => 'budi.setiawan@email.dev',
                'institution_name' => 'Universitas Contoh',
                'identification_type' => 'NIK',
                'is_active' => true,
            ],
        );

        Visitor::firstOrCreate(
            ['identification_number' => '1122334455667788'],
            [
                'name' => 'Siti Rahayu',
                'gender' => 'P',
                'phone' => '085678901234',
                'email' => 'siti.rahayu@email.dev',
                'institution_name' => 'Universitas Contoh',
                'identification_type' => 'NIK',
                'is_active' => true,
            ],
        );
    }
}
