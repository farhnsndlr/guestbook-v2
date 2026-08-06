<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Visitor;
use Illuminate\Database\Seeder;

class AppointmentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Creates minimal placeholder appointment records for development.
     */
    public function run(): void
    {
        $visitor = Visitor::where('email', 'budi.setiawan@email.dev')->first();
        $staff = Staff::where('email', 'pegawai.dev@ditdaya.kemdiktisaintek.go.id')->first();
        $service = Service::where('code', 'KONSULTASI')->first();

        if (! $visitor || ! $staff || ! $service) {
            return;
        }

        // Ensure staff has the service assigned
        if (! $staff->services()->where('service_id', $service->id)->exists()) {
            $staff->services()->attach($service->id);
        }

        Appointment::firstOrCreate(
            [
                'visitor_id' => $visitor->id,
                'scheduled_at' => now()->addDays(3)->setHour(10)->setMinute(0),
            ],
            [
                'staff_id' => $staff->id,
                'service_id' => $service->id,
                'purpose' => '[DEV] Konsultasi program pendidikan tinggi',
                'status' => 'Pending',
            ],
        );
    }
}
