<?php

namespace App\Services;

use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamMembership;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TeamManagementService
{
    /** @param array{code:string,name:string,description?:?string,is_active:bool,staff_ids:list<string>,leader_staff_id:?string,service_ids:list<string>} $data */
    public function create(array $data): Team
    {
        return DB::transaction(function () use ($data): Team {
            $team = Team::create($this->teamAttributes($data));
            $this->syncMembers($team, $data['staff_ids']);
            $this->syncServices($team, $data['service_ids']);
            $this->syncLeader($team, $data['leader_staff_id']);

            return $team->refresh();
        });
    }

    /** @param array{code:string,name:string,description?:?string,is_active:bool,staff_ids:list<string>,leader_staff_id:?string,service_ids:list<string>} $data */
    public function update(Team $team, array $data): Team
    {
        return DB::transaction(function () use ($team, $data): Team {
            $lockedTeam = Team::query()->lockForUpdate()->findOrFail($team->id);
            $lockedTeam->update($this->teamAttributes($data));
            $this->syncMembers($lockedTeam, $data['staff_ids']);
            $this->syncServices($lockedTeam, $data['service_ids']);
            $this->syncLeader($lockedTeam, $data['leader_staff_id']);

            return $lockedTeam->refresh();
        });
    }

    public function addMember(Team $team, Staff $staff): TeamMembership
    {
        $this->ensureActive($team, $staff);

        return DB::transaction(function () use ($team, $staff): TeamMembership {
            Team::query()->whereKey($team->id)->lockForUpdate()->firstOrFail();
            $membership = TeamMembership::query()->whereBelongsTo($team)->whereBelongsTo($staff)->lockForUpdate()->first();
            if ($membership !== null) {
                $membership->update(['is_active' => true, 'joined_at' => $membership->joined_at ?? now(), 'left_at' => null]);

                return $membership->refresh();
            }

            return TeamMembership::create(['team_id' => $team->id, 'staff_id' => $staff->id, 'is_active' => true, 'joined_at' => now()]);
        });
    }

    public function deactivateMember(Team $team, Staff $staff, ?Staff $replacementLeader = null): TeamMembership
    {
        return DB::transaction(function () use ($team, $staff, $replacementLeader): TeamMembership {
            Team::query()->whereKey($team->id)->lockForUpdate()->firstOrFail();
            $membership = TeamMembership::query()->whereBelongsTo($team)->whereBelongsTo($staff)->lockForUpdate()->firstOrFail();
            if ($membership->is_leader && $replacementLeader !== null) {
                $this->setLeader($team, $replacementLeader);
            }
            $membership->update(['is_active' => false, 'is_leader' => false, 'left_at' => now()]);

            return $membership->refresh();
        });
    }

    public function setLeader(Team $team, Staff $staff): TeamMembership
    {
        return DB::transaction(function () use ($team, $staff): TeamMembership {
            Team::query()->whereKey($team->id)->lockForUpdate()->firstOrFail();
            $membership = TeamMembership::query()->whereBelongsTo($team)->whereBelongsTo($staff)->where('is_active', true)->lockForUpdate()->first();
            if ($membership === null || ! $staff->is_active || $staff->trashed()) {
                throw ValidationException::withMessages(['leader_staff_id' => 'Ketua harus merupakan anggota aktif Tim Kerja.']);
            }
            TeamMembership::query()->whereBelongsTo($team)->where('is_leader', true)->lockForUpdate()->update(['is_leader' => false]);
            $membership->update(['is_leader' => true]);

            return $membership->refresh();
        });
    }

    public function clearLeader(Team $team): void
    {
        DB::transaction(function () use ($team): void {
            Team::query()->whereKey($team->id)->lockForUpdate()->firstOrFail();
            TeamMembership::query()->whereBelongsTo($team)->where('is_leader', true)->lockForUpdate()->update(['is_leader' => false]);
        });
    }

    /** @param list<string> $staffIds */
    public function syncMembers(Team $team, array $staffIds): void
    {
        DB::transaction(function () use ($team, $staffIds): void {
            Team::query()->whereKey($team->id)->lockForUpdate()->firstOrFail();
            $staff = Staff::query()->whereKey($staffIds)->lockForUpdate()->get();
            if ($staff->count() !== count(array_unique($staffIds)) || $staff->contains(fn (Staff $member): bool => ! $member->is_active || $member->trashed())) {
                throw ValidationException::withMessages(['staff_ids' => 'Semua anggota harus merupakan Pegawai aktif.']);
            }
            $active = TeamMembership::query()->whereBelongsTo($team)->where('is_active', true)->lockForUpdate()->get();
            foreach ($active->whereNotIn('staff_id', $staffIds) as $membership) {
                $membership->update(['is_active' => false, 'is_leader' => false, 'left_at' => now()]);
            }
            foreach ($staff as $member) {
                $membership = TeamMembership::query()->whereBelongsTo($team)->whereBelongsTo($member)->first();
                $membership?->update(['is_active' => true, 'left_at' => null, 'joined_at' => $membership->joined_at ?? now()])
                    ?? TeamMembership::create(['team_id' => $team->id, 'staff_id' => $member->id, 'is_active' => true, 'joined_at' => now()]);
            }
        });
    }

    public function mapService(Team $team, Service $service): void
    {
        $this->ensureMappable($team, $service);
        DB::table('team_service')->updateOrInsert(
            ['team_id' => $team->id, 'service_id' => $service->id],
            ['id' => (string) Str::uuid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    public function deactivateService(Team $team, Service $service): void
    {
        DB::table('team_service')->where(['team_id' => $team->id, 'service_id' => $service->id])->update(['is_active' => false, 'updated_at' => now()]);
    }

    /** @param list<string> $serviceIds */
    public function syncServices(Team $team, array $serviceIds): void
    {
        DB::transaction(function () use ($team, $serviceIds): void {
            Team::query()->whereKey($team->id)->lockForUpdate()->firstOrFail();
            $services = Service::query()->whereKey($serviceIds)->lockForUpdate()->get();
            if ($services->count() !== count(array_unique($serviceIds)) || $services->contains(fn (Service $service): bool => ! $service->is_active || $service->trashed())) {
                throw ValidationException::withMessages(['service_ids' => 'Semua layanan harus aktif.']);
            }
            DB::table('team_service')->where('team_id', $team->id)->where('is_active', true)->whereNotIn('service_id', $serviceIds)->update(['is_active' => false, 'updated_at' => now()]);
            foreach ($services as $service) {
                $this->mapService($team, $service);
            }
        });
    }

    private function syncLeader(Team $team, ?string $leaderStaffId): void
    {
        if ($leaderStaffId === null) {
            $this->clearLeader($team);

            return;
        }
        $this->setLeader($team, Staff::query()->findOrFail($leaderStaffId));
    }

    /** @param array{code:string,name:string,description?:?string,is_active:bool} $data */
    private function teamAttributes(array $data): array
    {
        return ['code' => strtoupper(trim($data['code'])), 'name' => trim($data['name']), 'description' => filled($data['description'] ?? null) ? trim($data['description']) : null, 'is_active' => $data['is_active']];
    }

    private function ensureActive(Team $team, Staff $staff): void
    {
        if (! $team->is_active || $team->trashed() || ! $staff->is_active || $staff->trashed()) {
            throw ValidationException::withMessages(['staff_ids' => 'Tim Kerja dan Pegawai harus aktif.']);
        }
    }

    private function ensureMappable(Team $team, Service $service): void
    {
        if (! $team->is_active || $team->trashed() || ! $service->is_active || $service->trashed()) {
            throw ValidationException::withMessages(['service_ids' => 'Tim Kerja dan Layanan harus aktif.']);
        }
    }
}
