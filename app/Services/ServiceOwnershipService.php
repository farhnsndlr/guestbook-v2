<?php

namespace App\Services;

use App\Enums\PermissionName;
use App\Models\Service;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ServiceOwnershipService
{
    public function assignOwnerTeam(Service $service, Team $team, User $actor): void
    {
        $this->updateOwnership($service, $team, $actor, null);
    }

    /**
     * Update service owner team and optionally sync handler teams.
     *
     * @param  list<string>|null  $handlerTeamIds
     *
     * @throws InvalidArgumentException
     */
    public function updateOwnership(Service $service, Team $team, User $actor, ?array $handlerTeamIds = null): void
    {
        DB::transaction(function () use ($service, $team, $actor, $handlerTeamIds): void {
            $team = Team::query()->lockForUpdate()->findOrFail($team->id);
            $service = Service::query()->lockForUpdate()->findOrFail($service->id);

            if (! $service->is_active || $service->trashed()) {
                throw new InvalidArgumentException('Layanan tidak aktif.');
            }

            if (! $team->is_active || $team->trashed()) {
                throw new InvalidArgumentException('Unit kerja penanggung jawab tidak aktif.');
            }

            if ($handlerTeamIds !== null) {
                $uniqueHandlerIds = array_values(array_unique($handlerTeamIds));

                if (! in_array($team->id, $uniqueHandlerIds, true)) {
                    throw new InvalidArgumentException('Owner wajib merupakan pengampu aktif layanan.');
                }

                $validTeams = Team::query()
                    ->lockForUpdate()
                    ->whereIn('id', $uniqueHandlerIds)
                    ->where('is_active', true)
                    ->whereNull('deleted_at')
                    ->get();

                if ($validTeams->count() !== count($uniqueHandlerIds)) {
                    throw new InvalidArgumentException('Satu atau lebih tim pengampu tidak valid atau tidak aktif.');
                }

                if ($service->isLeadershipCorrespondence()) {
                    $sekpri = $validTeams->firstWhere('code', 'SEKPRI');
                    if (! $sekpri && ! $actor->can(PermissionName::SERVICES_OWNERSHIP_OVERRIDE->value)) {
                        throw new InvalidArgumentException('Layanan Korespondensi Pimpinan terproteksi dan hanya dapat dikelola oleh Unit Kerja Sekretariat Pimpinan (SEKPRI).');
                    }
                    if ($team->code !== 'SEKPRI' && ! $actor->can(PermissionName::SERVICES_OWNERSHIP_OVERRIDE->value)) {
                        throw new InvalidArgumentException('Layanan Korespondensi Pimpinan terproteksi dan hanya dapat dikelola oleh Unit Kerja Sekretariat Pimpinan (SEKPRI).');
                    }
                }

                // Deactivate handlers no longer in the list
                DB::table('team_service')
                    ->where('service_id', $service->id)
                    ->where('is_active', true)
                    ->whereNotIn('team_id', $uniqueHandlerIds)
                    ->update([
                        'is_active' => false,
                        'updated_at' => now(),
                    ]);

                // Activate or insert current handlers
                foreach ($uniqueHandlerIds as $handlerId) {
                    $existing = DB::table('team_service')
                        ->where('service_id', $service->id)
                        ->where('team_id', $handlerId)
                        ->first();

                    if ($existing) {
                        if (! $existing->is_active) {
                            DB::table('team_service')
                                ->where('id', $existing->id)
                                ->update([
                                    'is_active' => true,
                                    'updated_at' => now(),
                                ]);
                        }
                    } else {
                        DB::table('team_service')->insert([
                            'id' => (string) Str::uuid(),
                            'service_id' => $service->id,
                            'team_id' => $handlerId,
                            'is_active' => true,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            } else {
                if (! $service->activeTeams()->whereKey($team->id)->exists()) {
                    throw new InvalidArgumentException('Owner wajib merupakan pengampu aktif layanan.');
                }

                if ($service->isLeadershipCorrespondence() && $team->code !== 'SEKPRI'
                    && ! $actor->can(PermissionName::SERVICES_OWNERSHIP_OVERRIDE->value)) {
                    throw new InvalidArgumentException('Layanan Korespondensi Pimpinan terproteksi dan hanya dapat dikelola oleh Unit Kerja Sekretariat Pimpinan (SEKPRI).');
                }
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
