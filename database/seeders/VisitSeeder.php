<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\Staff;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Database\Seeder;

class VisitSeeder extends Seeder
{
    public function run(): void
    {
        $visitor = Visitor::where('email', 'budi.setiawan@email.dev')->first();
        $staff = Staff::where('email', 'pegawai.dev@ditdaya.kemdiktisaintek.go.id')->first();
        $service = Service::where('code', 'KONSULTASI')->first();

        if (! $visitor || ! $staff || ! $service) {
            return;
        }

        Visit::firstOrCreate(
            [
                'visitor_id' => $visitor->id,
                'staff_id' => $staff->id,
                'visit_source' => 'Walk-in',
            ],
            [
                'service_id' => $service->id,
                'visit_status' => 'Created',
                'institution_name' => '[DEV] Universitas Contoh',
                'visitor_position' => '[DEV] Dosen',
                'notes' => '[DEV] Kunjungan contoh untuk pengembangan',
                'arrived_at' => now(),
            ],
        );
    }
}
