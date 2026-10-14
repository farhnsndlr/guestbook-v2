<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Populates the Ditdaya reference services (Daftar Layanan Ditdaya).
     * Codes are derived deterministically from the service names.
     */
    public function run(): void
    {
        $services = [
            ['code' => 'UJI-KOMPETENSI', 'queue_prefix' => 'K', 'name' => 'Layanan Uji Kompetensi', 'description' => 'Layanan uji kompetensi pendidik dan tenaga kependidikan'],
            ['code' => 'SERTIFIKASI-DOSEN', 'queue_prefix' => 'SD', 'name' => 'Layanan Sertifikasi Pendidik untuk Dosen', 'description' => 'Layanan sertifikasi pendidik untuk dosen'],
            ['code' => 'LKD-BKD', 'queue_prefix' => 'LK', 'name' => 'Layanan Laporan Kinerja Dosen Beban Kinerja Dosen (LKD/BKD)', 'description' => 'Layanan laporan kinerja dosen dan beban kinerja dosen (LKD/BKD)'],
            ['code' => 'MANAJEMEN-PTK', 'queue_prefix' => 'M', 'name' => 'Layanan Manajemen Pendidik dan Tenaga Kependidikan dan Perubahan Data Dosen', 'description' => 'Layanan manajemen pendidik dan tenaga kependidikan serta perubahan data dosen'],
            ['code' => 'PENINGKATAN-KOMPETENSI', 'queue_prefix' => 'PK', 'name' => 'Layanan Peningkatan Kompetensi Pendidik dan Tenaga Kependidikan', 'description' => 'Layanan peningkatan kompetensi pendidik dan tenaga kependidikan'],
            ['code' => 'BEASISWA', 'queue_prefix' => 'B', 'name' => 'Layanan Beasiswa', 'description' => 'Layanan beasiswa bagi pendidik dan tenaga kependidikan'],
            ['code' => 'PENDANAAN-SARPRAS', 'queue_prefix' => 'PS', 'name' => 'Layanan Pendanaan Sarpras', 'description' => 'Layanan pendanaan sarana dan prasarana'],
            ['code' => 'PAK', 'queue_prefix' => 'P', 'name' => 'Layanan Penilaian Angka Kredit (PAK)', 'description' => 'Layanan penilaian angka kredit (PAK)'],
        ];

        foreach ($services as $service) {
            Service::updateOrCreate(
                ['code' => $service['code']],
                [
                    'name' => $service['name'],
                    'queue_prefix' => $service['queue_prefix'],
                    'description' => $service['description'],
                    'is_active' => true,
                ],
            );
        }

        $this->call(LeadershipServiceSeeder::class);
    }
}
