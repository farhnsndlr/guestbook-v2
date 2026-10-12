<?php

namespace App\Services;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\LeadershipServiceAvailability;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LeadershipServiceAvailabilityService
{
    public function getForDate(?string $date = null): ?LeadershipServiceAvailability
    {
        $date = $date ?? now('Asia/Jakarta')->toDateString();

        return LeadershipServiceAvailability::with(['opener:id,name', 'closer:id,name'])
            ->whereDate('service_date', $date)
            ->first();
    }

    public function isActiveToday(): bool
    {
        return $this->isServiceActive();
    }

    public function isServiceActive(?string $date = null): bool
    {
        $availability = $this->getForDate($date);

        return $availability?->status === 'active';
    }

    public function open(User $actor, ?string $date = null): LeadershipServiceAvailability
    {
        if (! $actor->can(PermissionName::LeadershipCorrespondenceManage->value)
            && ! $actor->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value, RoleName::LEADERSHIP_SECRETARY->value])) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengelola kesiapan layanan ini.');
        }

        $date = $date ?? now('Asia/Jakarta')->toDateString();

        return DB::transaction(function () use ($actor, $date) {
            return LeadershipServiceAvailability::updateOrCreate(
                ['service_date' => $date],
                [
                    'status' => 'active',
                    'opened_by' => $actor->id,
                    'opened_at' => now(),
                    'closed_by' => null,
                    'closed_at' => null,
                ]
            );
        });
    }

    public function close(User $actor, ?string $date = null): LeadershipServiceAvailability
    {
        if (! $actor->can(PermissionName::LeadershipCorrespondenceManage->value)
            && ! $actor->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value, RoleName::LEADERSHIP_SECRETARY->value])) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengelola kesiapan layanan ini.');
        }

        $date = $date ?? now('Asia/Jakarta')->toDateString();

        return DB::transaction(function () use ($actor, $date) {
            return LeadershipServiceAvailability::updateOrCreate(
                ['service_date' => $date],
                [
                    'status' => 'inactive',
                    'closed_by' => $actor->id,
                    'closed_at' => now(),
                ]
            );
        });
    }

    public function activate(User $actor, ?string $date = null, ?string $notes = null): LeadershipServiceAvailability
    {
        return $this->open($actor, $date);
    }

    public function deactivate(User $actor, ?string $date = null, ?string $notes = null): LeadershipServiceAvailability
    {
        return $this->close($actor, $date);
    }
}
