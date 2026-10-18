<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\Visitor;
use App\Services\StaffAssignmentService;
use Illuminate\Database\Seeder;

class AppointmentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Creates a demo appointment using the seeded Farhan visitor, a qualified staff member,
     * and their authorized service. All references are resolved dynamically from seeded data.
     */
    public function run(): void
    {
        $visitor = Visitor::where('email', 'pengunjung@ditdaya.kemdiktisaintek.go.id')->first();
        $service = Service::query()->where('is_active', true)
            ->whereHas('activeTeams.activeStaff', fn ($query) => $query->where('staff.is_active', true))
            ->orderBy('code')
            ->first();

        if (! $visitor || ! $service) {
            return;
        }

        $team = $service->activeTeams()->whereHas('activeStaff')->orderBy('teams.id')->first();
        $staff = $team?->activeStaff()->orderBy('email')->first();

        if (! $staff) {
            return;
        }

        app(StaffAssignmentService::class)->assign($staff, $service->id);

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
