<?php

namespace Database\Seeders;

use App\Models\Position;
use App\Models\Staff;
use App\Models\Team;
use Illuminate\Database\Seeder;

class StaffSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Populates the Ditdaya reference staff (Data Pejabat Ditdaya).
     * Each staff member is linked to their reference position. Staff user
     * accounts are created separately (DatabaseSeeder) and mapped onto these
     * records by email — this seeder is the source of truth for staff data.
     */
    public function run(): void
    {
        $team = Team::where('code', 'TMPT')->first();

        if (! $team) {
            return;
        }

        $staffList = [
            ['name' => 'Sri Suning Susumawardani', 'position' => 'DIREKTUR'],
            ['name' => 'Santi Sayanti Agustina', 'position' => 'KASUBDIT-DOSEN'],
            ['name' => 'Windi Kurnia Lestari', 'position' => 'KASUBDIT-SARPRAS'],
            ['name' => 'Effi Setyowati', 'position' => 'KASUBBAG-TU'],
            ['name' => 'Juniarti Duwi Lestari', 'position' => 'KETUA-TIM-KARIR'],
            ['name' => 'Nafiron Musfiqinuddin', 'position' => 'KETUA-TIM-KOMPETENSI'],
            ['name' => 'Anis Apriliawati', 'position' => 'KETUA-TIM-KUALIFIKASI'],
            ['name' => 'Rini Nuzulul Furqoniyati', 'position' => 'KETUA-TIM-PHLN'],
            ['name' => 'Bagus Setiawan', 'position' => 'KETUA-TIM-SBSN'],
        ];

        foreach ($staffList as $index => $staff) {
            $email = 'pegawai' . ($index + 1) . '@ditdaya.kemdiktisaintek.go.id';
            $position = Position::where('code', $staff['position'])->first();

            Staff::firstOrCreate(
                ['email' => $email],
                [
                    'team_id' => $team->id,
                    'position_id' => $position?->id,
                    'user_id' => null,
                    'employee_number' => 'NIP-' . str_pad((string) ($index + 1), 5, '0', STR_PAD_LEFT),
                    'name' => $staff['name'],
                    'phone' => '0812' . str_pad((string) ($index + 1), 8, '0', STR_PAD_LEFT),
                    'is_active' => true,
                ],
            );
        }
    }
}
