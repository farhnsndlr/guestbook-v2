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
        $teams = [
            [
                'code' => 'SEKPRI',
                'name' => 'Sekretariat Pimpinan',
                'description' => 'Unit kerja sekretariat dan penanganan korespondensi pimpinan',
            ],
            [
                'code' => 'KOMPETENSI',
                'name' => 'Tim Kerja Kompetensi Pendidik dan Tenaga Kependidikan',
                'description' => 'Tim Kerja yang menangani uji kompetensi, sertifikasi, dan peningkatan kompetensi',
            ],
            [
                'code' => 'KARIER',
                'name' => 'Tim Kerja Karir Pendidik dan Tenaga Kependidikan',
                'description' => 'Tim Kerja yang menangani penilaian angka kredit (PAK) dan laporan beban kinerja dosen',
            ],
            [
                'code' => 'KUALIFIKASI',
                'name' => 'Tim Kerja Pembinaan Kualifikasi dan Beasiswa',
                'description' => 'Tim Kerja yang menangani layanan beasiswa dan kualifikasi pendidik',
            ],
            [
                'code' => 'SARPRAS',
                'name' => 'Tim Kerja Sarana dan Prasarana',
                'description' => 'Tim Kerja yang menangani pendanaan sarana dan prasarana',
            ],
            [
                'code' => 'TMPT',
                'name' => 'Tim Kerja Manajemen PTK',
                'description' => 'Tim Kerja yang menangani manajemen PTK dan perubahan data dosen',
            ],
        ];

        foreach ($teams as $team) {
            Team::updateOrCreate(
                ['code' => $team['code']],
                [
                    'name' => $team['name'],
                    'description' => $team['description'],
                    'is_active' => true,
                ],
            );
        }
    }
}
