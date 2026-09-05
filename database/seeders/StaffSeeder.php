<?php

namespace Database\Seeders;

use App\Models\Position;
use App\Models\Staff;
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
        $staffList = [
            ['name' => 'Sri Suning Kusumawardani', 'position' => 'Direktur Sumber Daya'],
            ['name' => 'Santi Sayanti Agustina', 'position' => 'Kasubdit Pengelolaan Dosen dan Tenaga Kependidikan'],
            ['name' => 'Windi Kurnia Lestari', 'position' => 'Kasubdit Sarana dan Prasarana'],
            ['name' => 'Effi Setyowati', 'position' => 'Kasubbag Tata Usaha Ditdaya'],
            ['name' => 'Juniarti Duwi Lestari', 'position' => 'Ketua Tim Kerja Karir Pendidik dan Tenaga Kependidikan'],
            ['name' => 'Nafiron Musfiqinuddin', 'position' => 'Ketua Tim Kerja Kompetensi Pendidik dan Tenaga Kependidikan'],
            ['name' => 'Anis Apriliawati', 'position' => 'Ketua Tim Kerja Pembinaan Kualifikasi Pendidik dan Tenaga Kependidikan'],
            ['name' => 'Rini Nuzulul Furqoniyati', 'position' => 'Ketua Tim Kerja PHLN dan Inisiasi K3 dan Laboratorium'],
            ['name' => 'Bagus Setiawan', 'position' => 'Ketua Tim Kerja SBSN dan KDP'],
        ];

        foreach ($staffList as $index => $staff) {
            $email = 'pegawai'.($index + 1).'@ditdaya.kemdiktisaintek.go.id';
            $position = Position::where('name', $staff['position'])->first();

            Staff::firstOrCreate(
                ['email' => $email],
                [
                    'position_id' => $position?->id,
                    'user_id' => null,
                    'name' => $staff['name'],
                    'phone' => '0812'.str_pad((string) ($index + 1), 8, '0', STR_PAD_LEFT),
                    'is_active' => true,
                ],
            );
        }
    }
}
