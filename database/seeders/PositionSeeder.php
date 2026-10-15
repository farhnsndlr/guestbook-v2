<?php

namespace Database\Seeders;

use App\Models\Position;
use Illuminate\Database\Seeder;

class PositionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Populates the Ditdaya reference positions (Data Pejabat Ditdaya).
     */
    public function run(): void
    {
        $positions = [
            ['name' => 'Direktur Sumber Daya', 'description' => 'Direktur Sumber Daya'],
            ['name' => 'Kasubdit Pengelolaan Dosen dan Tenaga Kependidikan', 'description' => 'Kasubdit Pengelolaan Dosen dan Tenaga Kependidikan'],
            ['name' => 'Kasubdit Sarana dan Prasarana', 'description' => 'Kasubdit Sarana dan Prasarana'],
            ['name' => 'Kasubbag Tata Usaha Ditdaya', 'description' => 'Kasubbag Tata Usaha Ditdaya'],
            ['name' => 'Ketua Tim Kerja Karir Pendidik dan Tenaga Kependidikan', 'description' => 'Ketua Tim Kerja Karir Pendidik dan Tenaga Kependidikan'],
            ['name' => 'Ketua Tim Kerja Kompetensi Pendidik dan Tenaga Kependidikan', 'description' => 'Ketua Tim Kerja Kompetensi Pendidik dan Tenaga Kependidikan'],
            ['name' => 'Ketua Tim Kerja Pembinaan Kualifikasi Pendidik dan Tenaga Kependidikan', 'description' => 'Ketua Tim Kerja Pembinaan Kualifikasi Pendidik dan Tenaga Kependidikan'],
            ['name' => 'Ketua Tim Kerja PHLN dan Inisiasi K3 dan Laboratorium', 'description' => 'Ketua Tim Kerja PHLN dan Inisiasi K3 dan Laboratorium'],
            ['name' => 'Ketua Tim Kerja SBSN dan KDP', 'description' => 'Ketua Tim Kerja SBSN dan KDP'],
            ['name' => 'Sekretaris Pimpinan', 'description' => 'Sekretaris Pimpinan'],
        ];

        foreach ($positions as $position) {
            Position::firstOrCreate(
                ['name' => $position['name']],
                [
                    'description' => $position['description'],
                    'is_active' => true,
                ],
            );
        }
    }
}
