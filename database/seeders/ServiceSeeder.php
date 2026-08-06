<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Populates initial visitor service types aligned with
     * legacy operational service categories.
     */
    public function run(): void
    {
        $services = [
            ['code' => 'KONSULTASI', 'name' => 'Konsultasi', 'description' => 'Layanan konsultasi dan diskusi teknis'],
            ['code' => 'KOORDINASI', 'name' => 'Koordinasi', 'description' => 'Koordinasi program dan kegiatan'],
            ['code' => 'PELAPORAN', 'name' => 'Pelaporan', 'description' => 'Penyampaian laporan dan pertanggungjawaban'],
            ['code' => 'AUDIENSI', 'name' => 'Audiensi', 'description' => 'Pertemuan audiensi dengan pimpinan'],
            ['code' => 'PENGAJUAN', 'name' => 'Pengajuan', 'description' => 'Pengajuan proposal, program, atau permohonan'],
            ['code' => 'VERIFIKASI', 'name' => 'Verifikasi', 'description' => 'Verifikasi data, dokumen, atau persyaratan'],
            ['code' => 'SOSIALISASI', 'name' => 'Sosialisasi', 'description' => 'Sosialisasi kebijakan, program, atau regulasi'],
            ['code' => 'MONEV', 'name' => 'Monitoring & Evaluasi', 'description' => 'Pemantauan dan evaluasi program kerja'],
        ];

        foreach ($services as $service) {
            Service::firstOrCreate(
                ['code' => $service['code']],
                [
                    'name' => $service['name'],
                    'description' => $service['description'],
                    'is_active' => true,
                ],
            );
        }
    }
}
