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
     * Creates a demo appointment using the seeded Farhan visitor, the first
     * seeded staff member, and the first Ditdaya service. All references are
     * resolved dynamically from the seeded data.
     */
    public function run(): void
    {
        $visitor = Visitor::where('email', 'pengunjung@ditdaya.kemdiktisaintek.go.id')->first();
        $staff = Staff::orderBy('email')->first();
        $service = Service::orderBy('code')->first();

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
                'purpose' => 'Layanan uji kompetensi',
                'status' => 'Pending',
            ],
        );
    }
}
