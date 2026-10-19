<?php

namespace App\Services;

use App\Enums\PermissionName;
use App\Models\Service;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class ServiceOwnershipService
{
    public function assignOwnerTeam(Service $service, Team $team, User $actor): void
    {
        DB::transaction(function () use ($service, $team, $actor): void {
            $team = Team::query()->lockForUpdate()->findOrFail($team->id);
            $service = Service::query()->lockForUpdate()->findOrFail($service->id);
            if (! $service->is_active || $service->trashed()) {
                throw new InvalidArgumentException('Layanan tidak aktif.');
            }
            if (! $team->is_active || $team->trashed() || ! $service->activeTeams()->whereKey($team->id)->exists()) {
                throw new InvalidArgumentException('Owner wajib merupakan pengampu aktif layanan.');
            }
            if ($service->isLeadershipCorrespondence() && $team->code !== 'SEKPRI'
                && ! $actor->can(PermissionName::SERVICES_OWNERSHIP_OVERRIDE->value)) {
                throw new InvalidArgumentException('Layanan Korespondensi Pimpinan terproteksi dan hanya dapat dikelola oleh Unit Kerja Sekretariat Pimpinan (SEKPRI).');
            }
            $oldTeamId = $service->owner_team_id;
            $service->forceFill(['owner_team_id' => $team->id])->save();
            Log::info('service_ownership_changed', [
                'service_id' => $service->id,
                'old_team' => $oldTeamId,
                'new_team' => $team->id,
                'actor_id' => $actor->id,
            ]);
        }, 3);
    }
}
