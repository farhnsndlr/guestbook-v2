<?php

namespace Database\Seeders;

use App\Models\Position;
use App\Models\Staff;
use App\Models\Team;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class StaffSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Populates the Ditdaya reference staff (Data Pejabat Ditdaya).
     * Each staff member is linked to their reference position and assigned to an owner Team.
     */
    public function run(): void
    {
        $this->call(TeamSeeder::class);

        $staffList = [
            ['name' => 'Sri Suning Kusumawardani', 'position' => 'Direktur Sumber Daya', 'team_code' => 'SEKPRI'],
            ['name' => 'Santi Sayanti Agustina', 'position' => 'Kasubdit Pengelolaan Dosen dan Tenaga Kependidikan', 'team_code' => 'TMPT'],
            ['name' => 'Windi Kurnia Lestari', 'position' => 'Kasubdit Sarana dan Prasarana', 'team_code' => 'SARPRAS'],
            ['name' => 'Effi Setyowati', 'position' => 'Kasubbag Tata Usaha Ditdaya', 'team_code' => 'SEKPRI'],
            ['name' => 'Juniarti Duwi Lestari', 'position' => 'Ketua Tim Kerja Karir Pendidik dan Tenaga Kependidikan', 'team_code' => 'KARIER'],
            ['name' => 'Nafiron Musfiqinuddin', 'position' => 'Ketua Tim Kerja Kompetensi Pendidik dan Tenaga Kependidikan', 'team_code' => 'KOMPETENSI'],
            ['name' => 'Anis Apriliawati', 'position' => 'Ketua Tim Kerja Pembinaan Kualifikasi Pendidik dan Tenaga Kependidikan', 'team_code' => 'SEKPRI'],
            ['name' => 'Rini Nuzulul Furqoniyati', 'position' => 'Ketua Tim Kerja PHLN dan Inisiasi K3 dan Laboratorium', 'team_code' => 'KUALIFIKASI'],
            ['name' => 'Bagus Setiawan', 'position' => 'Ketua Tim Kerja SBSN dan KDP', 'team_code' => 'SARPRAS'],
        ];

        foreach ($staffList as $index => $staff) {
            $email = 'pegawai'.($index + 1).'@ditdaya.kemdiktisaintek.go.id';
            $position = Position::where('name', $staff['position'])->first();

            $record = Staff::firstOrCreate(
                ['email' => $email],
                [
                    'position_id' => $position?->id,
                    'user_id' => null,
                    'name' => $staff['name'],
                    'phone' => '0812'.str_pad((string) ($index + 1), 8, '0', STR_PAD_LEFT),
                    'is_active' => true,
                ],
            );

            $team = Team::where('code', $staff['team_code'])->first();
            if ($team) {
                $record->teams()->syncWithoutDetaching([
                    $team->id => [
                        'id' => (string) Str::uuid(),
                        'is_active' => true,
                        'is_leader' => str_starts_with($staff['position'], 'Ketua Tim'),
                        'joined_at' => now(),
                    ],
                ]);
            }
        }
    }
}
