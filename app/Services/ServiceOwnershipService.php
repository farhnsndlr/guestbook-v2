<?php

namespace App\Services;

use App\Enums\PermissionName;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ServiceOwnershipService
{
    /**
     * Assign or change the primary owner team of a service.
     *
     * @param  list<string>|null  $staffIds
     *
     * @throws InvalidArgumentException
     */
    public function assignOwnerTeam(Service $service, Team $team, User $actor, ?array $staffIds = null): void
    {
        // 1. Guard Service active
        if (! $service->is_active || $service->trashed()) {
            throw new InvalidArgumentException("Layanan [{$service->name}] tidak aktif.");
        }

        // 2. Guard Team active
        if (! $team->is_active || $team->trashed()) {
            throw new InvalidArgumentException("Unit kerja [{$team->name}] tidak aktif.");
        }

        // 3. Leadership Protection Guard
        if ($service->isLeadershipCorrespondence()) {
            if ($team->code !== 'SEKPRI' && ! $actor->can(PermissionName::SERVICES_OWNERSHIP_OVERRIDE->value)) {
                throw new InvalidArgumentException('Layanan Korespondensi Pimpinan terproteksi dan hanya dapat dikelola oleh Unit Kerja Sekretariat Pimpinan (SEKPRI).');
            }
        }

        DB::transaction(function () use ($service, $team, $actor, $staffIds) {
            $currentOwner = $service->activeTeams()->orderBy('name')->first();
            $oldTeamId = $currentOwner?->id;

            // Update team_service: attach new team if not attached
            $service->teams()->syncWithoutDetaching([
                $team->id => [
                    'id' => (string) Str::uuid(),
                    'is_active' => true,
                ],
            ]);

            // If changing owner team from a different team, deactivate or detach previous primary association
            if ($oldTeamId && $oldTeamId !== $team->id) {
                // Detach old team from this service
                $service->teams()->detach($oldTeamId);
            }

            // Sync staff if provided
            if ($staffIds !== null) {
                $this->syncTeamStaff($team, $staffIds);
            }

            // Guard: Team owner should have at least one active staff member
            if (! $team->activeStaff()->exists()) {
                Log::warning('service_ownership_warning', [
                    'service_id' => $service->id,
                    'team_id' => $team->id,
                    'message' => 'Unit kerja penanggung jawab belum memiliki pegawai aktif.',
                ]);
            }

            // Structured audit logging
            Log::info('service_ownership_changed', [
                'service_id' => $service->id,
                'old_team' => $oldTeamId,
                'new_team' => $team->id,
                'actor_id' => $actor->id,
            ]);
        });
    }

    /**
     * Sync staff members of the owner team.
     *
     * @param  list<string>  $staffIds
     *
     * @throws InvalidArgumentException
     */
    public function syncTeamStaff(Team $team, array $staffIds): void
    {
        // Guard all provided staff IDs belong to active staff
        $validStaff = Staff::query()
            ->whereIn('id', $staffIds)
            ->where('is_active', true)
            ->pluck('id')
            ->all();

        if (count($validStaff) !== count($staffIds)) {
            throw new InvalidArgumentException('Satu atau lebih pegawai yang dipilih tidak aktif atau tidak ditemukan.');
        }

        $syncData = [];
        foreach ($validStaff as $sId) {
            $syncData[$sId] = [
                'id' => (string) Str::uuid(),
                'is_active' => true,
                'is_leader' => false,
                'joined_at' => now(),
            ];
        }

        $team->staff()->syncWithoutDetaching($syncData);
    }
}
