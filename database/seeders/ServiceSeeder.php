<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\Team;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ServiceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Populates the Ditdaya reference services (Daftar Layanan Ditdaya)
     * and maps each service to its responsible owner Team.
     */
    public function run(): void
    {
        $this->call(TeamSeeder::class);

        $services = [
            ['code' => 'UJI-KOMPETENSI', 'team_code' => 'KOMPETENSI', 'queue_prefix' => 'K', 'name' => 'Layanan Uji Kompetensi', 'description' => 'Layanan uji kompetensi pendidik dan tenaga kependidikan'],
            ['code' => 'SERTIFIKASI-DOSEN', 'team_code' => 'KOMPETENSI', 'queue_prefix' => 'SD', 'name' => 'Layanan Sertifikasi Pendidik untuk Dosen', 'description' => 'Layanan sertifikasi pendidik untuk dosen'],
            ['code' => 'LKD-BKD', 'team_code' => 'KARIER', 'queue_prefix' => 'LK', 'name' => 'Layanan Laporan Kinerja Dosen Beban Kinerja Dosen (LKD/BKD)', 'description' => 'Layanan laporan kinerja dosen dan beban kinerja dosen (LKD/BKD)'],
            ['code' => 'MANAJEMEN-PTK', 'team_code' => 'TMPT', 'queue_prefix' => 'M', 'name' => 'Layanan Manajemen Pendidik dan Tenaga Kependidikan dan Perubahan Data Dosen', 'description' => 'Layanan manajemen pendidik dan tenaga kependidikan serta perubahan data dosen'],
            ['code' => 'PENINGKATAN-KOMPETENSI', 'team_code' => 'KOMPETENSI', 'queue_prefix' => 'PK', 'name' => 'Layanan Peningkatan Kompetensi Pendidik dan Tenaga Kependidikan', 'description' => 'Layanan peningkatan kompetensi pendidik dan tenaga kependidikan'],
            ['code' => 'BEASISWA', 'team_code' => 'KUALIFIKASI', 'queue_prefix' => 'B', 'name' => 'Layanan Beasiswa', 'description' => 'Layanan beasiswa bagi pendidik dan tenaga kependidikan'],
            ['code' => 'PENDANAAN-SARPRAS', 'team_code' => 'SARPRAS', 'queue_prefix' => 'PS', 'name' => 'Layanan Pendanaan Sarpras', 'description' => 'Layanan pendanaan sarana dan prasarana'],
            ['code' => 'PAK', 'team_code' => 'KARIER', 'queue_prefix' => 'P', 'name' => 'Layanan Penilaian Angka Kredit (PAK)', 'description' => 'Layanan penilaian angka kredit (PAK)'],
        ];

        foreach ($services as $item) {
            $service = Service::where('code', $item['code'])->first()
                ?? Service::where('queue_prefix', $item['queue_prefix'])->first();

            if ($service) {
                $service->update([
                    'code' => $item['code'],
                    'name' => $item['name'],
                    'queue_prefix' => $item['queue_prefix'],
                    'description' => $item['description'],
                    'is_active' => true,
                ]);
            } else {
                $service = Service::create([
                    'code' => $item['code'],
                    'name' => $item['name'],
                    'queue_prefix' => $item['queue_prefix'],
                    'description' => $item['description'],
                    'is_active' => true,
                ]);
            }

            $team = Team::where('code', $item['team_code'])->first();
            if ($team) {
                $service->teams()->syncWithoutDetaching([
                    $team->id => [
                        'id' => (string) Str::uuid(),
                        'is_active' => true,
                    ],
                ]);
            }
        }

        $this->call(LeadershipServiceSeeder::class);
    }
}
