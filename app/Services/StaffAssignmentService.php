<?php

namespace App\Services;

use App\Models\Service;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Mapping mutations lock Staff rows by ascending ID before Service rows by ascending ID.
 * Callers must not acquire these locks in reverse order; database transactions roll back failures.
 */
class StaffAssignmentService
{
    /**
     * Assign a service to a staff member.
     *
     * @throws InvalidArgumentException
     */
    public function assign(Staff $staff, string $serviceId): void
    {
        DB::transaction(function () use ($staff, $serviceId): void {
            $staff = Staff::query()->lockForUpdate()->findOrFail($staff->id);
            $service = Service::query()->lockForUpdate()->findOrFail($serviceId);
            $this->validateStaffAndService($staff, $service);

            $staff->services()->syncWithoutDetaching([$serviceId]);
        }, 3);
    }

    /**
     * Bulk sync services for a staff member.
     *
     * @param  list<string>  $serviceIds
     *
     * @throws InvalidArgumentException
     */
    public function sync(Staff $staff, array $serviceIds): void
    {
        DB::transaction(function () use ($staff, $serviceIds): void {
            $staff = Staff::query()->lockForUpdate()->findOrFail($staff->id);
            $uniqueIds = array_values(array_unique($serviceIds));

            if (! empty($uniqueIds)) {
                $services = Service::query()->whereKey($uniqueIds)->orderBy('id')->lockForUpdate()->get();
                if ($services->count() !== count($uniqueIds)) {
                    throw new InvalidArgumentException('Satu atau lebih layanan tidak ditemukan.');
                }
                foreach ($services as $service) {
                    $this->validateStaffAndService($staff, $service);
                }
            }

            $staff->services()->sync($uniqueIds);
        }, 3);
    }

    /**
     * Bulk sync staff members for a service.
     *
     * @param  list<string>  $staffIds
     *
     * @throws InvalidArgumentException
     */
    public function syncStaffForService(Service $service, array $staffIds): void
    {
        DB::transaction(function () use ($service, $staffIds): void {
            $uniqueStaffIds = array_values(array_unique($staffIds));
            // Canonical mapping lock order: Staff IDs ascending, then Service IDs ascending.
            $staffList = Staff::query()->whereKey($uniqueStaffIds)->orderBy('id')->lockForUpdate()->get();
            $service = Service::query()->lockForUpdate()->findOrFail($service->id);
            if (! $service->is_active || $service->trashed()) {
                throw new InvalidArgumentException("Layanan [{$service->name}] tidak aktif.");
            }

            if (! empty($uniqueStaffIds)) {
                if ($staffList->count() !== count($uniqueStaffIds)) {
                    throw new InvalidArgumentException('Satu atau lebih pegawai tidak ditemukan.');
                }
                foreach ($staffList as $staff) {
                    $this->validateStaffAndService($staff, $service);
                }
            }

            $service->staff()->sync($uniqueStaffIds);
        }, 3);
    }

    /**
     * Remove a service assignment from a staff member.
     */
    public function remove(Staff $staff, string $serviceId): void
    {
        DB::transaction(function () use ($staff, $serviceId): void {
            $staff = Staff::query()->lockForUpdate()->findOrFail($staff->id);
            Service::withTrashed()->whereKey($serviceId)->lockForUpdate()->firstOrFail();
            $staff->services()->detach($serviceId);
        }, 3);
    }

    /**
     * Validate that staff and service are active, email is valid, and team consistency holds.
     *
     * @throws InvalidArgumentException
     */
    private function validateStaffAndService(Staff $staff, Service $service): void
    {
        if (! $staff->is_active || $staff->trashed()) {
            throw new InvalidArgumentException('Hanya pegawai aktif yang dapat menerima penugasan layanan.');
        }

        if (! $service->is_active || $service->trashed()) {
            throw new InvalidArgumentException('Hanya layanan aktif yang dapat ditugaskan.');
        }

        $resolvedEmail = $staff->resolveEmail();
        if ($resolvedEmail === null) {
            throw ValidationException::withMessages(['services' => "Pegawai [{$staff->name}] tidak memiliki alamat email yang valid untuk dipetakan ke layanan."]);
        }

        $teams = $staff->activeTeams()->get();
        if ($teams->count() !== 1 || ! $teams->sole()->activeServices()->whereKey($service->id)->exists()) {
            throw ValidationException::withMessages(['services' => "Tim aktif pegawai [{$staff->name}] tidak valid atau bukan pengampu layanan [{$service->name}]."]);
        }
    }
}
