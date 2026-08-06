<?php

namespace App\Services;

use App\Models\Service;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;

class StaffAssignmentService
{
    /**
     * Assign a service to a staff member.
     *
     * @throws \InvalidArgumentException
     */
    public function assign(Staff $staff, string $serviceId): void
    {
        if (! $staff->is_active) {
            throw new \InvalidArgumentException('Hanya pegawai aktif yang dapat menerima penugasan layanan.');
        }

        $service = Service::findOrFail($serviceId);

        if (! $service->is_active) {
            throw new \InvalidArgumentException('Hanya layanan aktif yang dapat ditugaskan.');
        }

        DB::transaction(function () use ($staff, $serviceId) {
            // attach() handles duplicate prevention via pivot unique constraint
            $staff->services()->syncWithoutDetaching([$serviceId]);
        });
    }

    /**
     * Remove a service assignment from a staff member.
     */
    public function remove(Staff $staff, string $serviceId): void
    {
        DB::transaction(function () use ($staff, $serviceId) {
            $staff->services()->detach($serviceId);
        });
    }
}
