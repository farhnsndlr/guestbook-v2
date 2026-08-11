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
            ['code' => 'DIREKTUR', 'name' => 'Direktur Sumber Daya', 'description' => 'Direktur Sumber Daya'],
            ['code' => 'KASUBDIT-DOSEN', 'name' => 'Kasubdit Pengelolaan Dosen dan Tenaga Kependidikan', 'description' => 'Kasubdit Pengelolaan Dosen dan Tenaga Kependidikan'],
            ['code' => 'KASUBDIT-SARPRAS', 'name' => 'Kasubdit Sarana dan Prasarana', 'description' => 'Kasubdit Sarana dan Prasarana'],
            ['code' => 'KASUBBAG-TU', 'name' => 'Kasubbag Tata Usaha Ditdaya', 'description' => 'Kasubbag Tata Usaha Ditdaya'],
            ['code' => 'KETUA-TIM-KARIR', 'name' => 'Ketua Tim Kerja Karir Pendidik dan Tenaga Kependidikan', 'description' => 'Ketua Tim Kerja Karir Pendidik dan Tenaga Kependidikan'],
            ['code' => 'KETUA-TIM-KOMPETENSI', 'name' => 'Ketua Tim Kerja Kompetensi Pendidik dan Tenaga Kependidikan', 'description' => 'Ketua Tim Kerja Kompetensi Pendidik dan Tenaga Kependidikan'],
            ['code' => 'KETUA-TIM-KUALIFIKASI', 'name' => 'Ketua Tim Kerja Pembinaan Kualifikasi Pendidik dan Tenaga Kependidikan', 'description' => 'Ketua Tim Kerja Pembinaan Kualifikasi Pendidik dan Tenaga Kependidikan'],
            ['code' => 'KETUA-TIM-PHLN', 'name' => 'Ketua Tim Kerja PHLN dan Inisiasi K3 dan Laboratorium', 'description' => 'Ketua Tim Kerja PHLN dan Inisiasi K3 dan Laboratorium'],
            ['code' => 'KETUA-TIM-SBSN', 'name' => 'Ketua Tim Kerja SBSN dan KDP', 'description' => 'Ketua Tim Kerja SBSN dan KDP'],
        ];

        foreach ($positions as $position) {
            Position::firstOrCreate(
                ['code' => $position['code']],
                [
                    'name' => $position['name'],
                    'description' => $position['description'],
                    'is_active' => true,
                ],
            );
        }
    }
}
