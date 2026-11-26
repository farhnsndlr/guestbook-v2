<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AssignmentValidationService
{
    /**
     * Determine if a service, team, and staff combination is valid for assignment.
     */
    public function canAssign(Service $service, Team $team, Staff $staff): bool
    {
        try {
            $this->validateAssignment($service, $team, $staff);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * Validate the entire Service -> Team -> Staff chain.
     * Throws an InvalidArgumentException with a descriptive message upon violation.
     *
     * @throws InvalidArgumentException
     */
    public function validateAssignment(Service $service, Team $team, Staff $staff): void
    {
        // 1. Service must be active and not deleted
        if (! $service->is_active || $service->trashed()) {
            throw new InvalidArgumentException("Layanan [{$service->name}] tidak aktif.");
        }

        // 2. Team must be active and not deleted
        if (! $team->is_active || $team->trashed()) {
            throw new InvalidArgumentException("Unit kerja [{$team->name}] tidak aktif.");
        }

        // 3. Team must be an authorized active owner/handler for this service
        $isTeamHandlingService = $team->activeServices()
            ->where('services.id', $service->id)
            ->exists();

        if (! $isTeamHandlingService) {
            throw new InvalidArgumentException("Unit kerja [{$team->name}] tidak memiliki wewenang menangani layanan [{$service->name}].");
        }

        // 4. Staff must be active and not deleted
        if (! $staff->is_active || $staff->trashed()) {
            throw new InvalidArgumentException("Pegawai [{$staff->name}] tidak aktif.");
        }

        // 5. Staff must be an active member of this team
        $isMemberOfTeam = $team->activeStaff()
            ->where('staff.id', $staff->id)
            ->exists();

        if (! $isMemberOfTeam) {
            throw new InvalidArgumentException("Pegawai [{$staff->name}] bukan merupakan anggota aktif dari unit kerja [{$team->name}].");
        }

        // 6. Leadership Correspondence guard: must be SEKPRI team and staff must hold Sekretaris Pimpinan role
        if ($service->isLeadershipCorrespondence()) {
            if ($team->code !== 'SEKPRI') {
                throw new InvalidArgumentException('Layanan Korespondensi Pimpinan hanya dapat ditugaskan ke Unit Kerja Sekretariat Pimpinan (SEKPRI).');
            }

            $user = $staff->relationLoaded('user') ? $staff->user : $staff->user;
            if (! $user || ! $user->hasRole(RoleName::LEADERSHIP_SECRETARY->value)) {
                throw new InvalidArgumentException('Penanggung jawab layanan Korespondensi Pimpinan harus memiliki peran Sekretaris Pimpinan.');
            }
        }
    }

    /**
     * Resolve and validate eligibility for a new assignment, not an existing ticket transition.
     */
    public function eligibleTeam(Service $service, Staff $staff): Team
    {
        $teams = $staff->activeTeams()->get();
        if ($teams->count() !== 1) {
            throw new InvalidArgumentException('Pegawai wajib memiliki tepat satu tim aktif.');
        }
        $team = $teams->sole();
        $this->validateAssignment($service, $team, $staff);
        if ($staff->resolveEmail() === null) {
            throw new InvalidArgumentException('Email efektif pegawai tidak valid.');
        }

        return $team;
    }

    /** @param Collection<int, Staff> $candidates */
    public function defaultCandidate(Service $service, Collection $candidates): ?Staff
    {
        $owner = $service->owner_team_id !== null
            ? $service->activeTeams()->whereKey($service->owner_team_id)->first()
            : ($service->isLeadershipCorrespondence()
                ? $service->activeTeams()->where('code', 'SEKPRI')->first()
                : null);

        $leaderId = $owner?->leader()->value('staff.id');

        return $leaderId === null ? null : $candidates->firstWhere('id', $leaderId);
    }

    /** @return Collection<int, Staff> */
    public function candidates(Service $service, ?string $visitDate = null): Collection
    {
        $handlerTeamIds = $service->activeTeams()->pluck('teams.id')->all();

        return Staff::query()->active()
            ->whereHas('activeTeams', fn ($query) => $query->whereIn('teams.id', $handlerTeamIds))
            ->with(['user:id,email', 'activeTeams'])->orderBy('name')->get()
            ->filter(function (Staff $staff) use ($service, $visitDate): bool {
                try {
                    $team = $this->eligibleTeam($service, $staff);

                    return $visitDate === null || app(ServiceAvailabilityService::class)->isAvailableForService($team, $service->id, $visitDate);
                } catch (InvalidArgumentException) {
                    return false;
                }
            })->values();
    }

    /**
     * Validate an existing meeting (Visit or Appointment) assignment.
     *
     * @throws InvalidArgumentException
     */
    public function validateMeetingAssignment(Visit|Appointment $meeting): void
    {
        // Legacy queue/team snapshots may lack both assignment metadata fields.
        if ($meeting->assigned_by !== null && $meeting->assigned_at === null) {
            throw new InvalidArgumentException('Waktu penugasan resmi wajib ditetapkan.');
        }
        if ($meeting->team_id === null || $meeting->staff_id === null) {
            throw new InvalidArgumentException('Tim dan pegawai penanggung jawab wajib ditetapkan.');
        }

        $service = $meeting->relationLoaded('service') ? $meeting->service : Service::find($meeting->service_id);
        $team = $meeting->relationLoaded('team') ? $meeting->team : Team::withTrashed()->find($meeting->team_id);
        $staff = $meeting->relationLoaded('staff') ? $meeting->staff : Staff::withTrashed()->find($meeting->staff_id);

        if (! $service) {
            throw new InvalidArgumentException('Layanan tidak ditemukan.');
        }

        if (! $team || ! $staff) {
            throw new InvalidArgumentException('Tim atau pegawai penanggung jawab tidak ditemukan.');
        }

        $this->validateAssignment($service, $team, $staff);
    }

    /**
     * Resolve an eligible active SEKPRI team and staff PIC for automatic Leadership Correspondence assignment.
     *
     * @return array{team: Team, staff: Staff}
     *
     * @throws InvalidArgumentException
     */
    public function resolveDefaultSekpriAssignment(Service $service, ?string $preferredStaffId = null): array
    {
        if (! $service->is_active || $service->trashed()) {
            throw new InvalidArgumentException("Layanan [{$service->name}] tidak aktif.");
        }

        if (! $service->isLeadershipCorrespondence()) {
            throw new InvalidArgumentException("Layanan [{$service->name}] bukan layanan Korespondensi Pimpinan.");
        }

        if (filled($preferredStaffId)) {
            $preferredStaff = Staff::query()->with(['user:id,email', 'activeTeams'])->find($preferredStaffId);
            if (! $preferredStaff) {
                throw new InvalidArgumentException('Petugas SEKPRI yang dipilih tidak ditemukan.');
            }

            $team = $this->eligibleTeam($service, $preferredStaff);

            return ['team' => $team, 'staff' => $preferredStaff];
        }

        $candidates = $this->candidates($service);
        $selectedStaff = $this->defaultCandidate($service, $candidates);

        if (! $selectedStaff instanceof Staff) {
            // Deterministic fallback when no eligible SEKPRI leader exists:
            // prioritize longest-tenured active SEKPRI membership (joined_at ASC, staff.created_at ASC, staff.id ASC)
            // instead of alphabetical name ordering.
            $sekpriTeam = $service->activeTeams()->where('code', 'SEKPRI')->first();
            $orderedFallbackIds = $sekpriTeam !== null
                ? DB::table('team_memberships')
                    ->join('staff', 'staff.id', '=', 'team_memberships.staff_id')
                    ->where('team_memberships.team_id', $sekpriTeam->id)
                    ->where('team_memberships.is_active', true)
                    ->orderByRaw('COALESCE(team_memberships.joined_at, team_memberships.created_at) asc')
                    ->orderBy('staff.created_at')
                    ->orderBy('staff.id')
                    ->pluck('team_memberships.staff_id')
                    ->all()
                : [];

            foreach ($orderedFallbackIds as $candidateStaffId) {
                $match = $candidates->firstWhere('id', $candidateStaffId);
                if ($match instanceof Staff) {
                    $selectedStaff = $match;
                    break;
                }
            }

            $selectedStaff ??= $candidates
                ->sortBy([['created_at', 'asc'], ['id', 'asc']])
                ->first();
        }

        if (! $selectedStaff instanceof Staff) {
            throw new InvalidArgumentException('Layanan Korespondensi Pimpinan belum memiliki petugas Sekretariat Pimpinan (SEKPRI) aktif yang memenuhi syarat untuk ditugaskan.');
        }

        $team = $this->eligibleTeam($service, $selectedStaff);

        return ['team' => $team, 'staff' => $selectedStaff];
    }

    /**
     * Assert a service has at least one active owner team.
     *
     * @throws InvalidArgumentException
     */
    public function assertServiceHasOwnerTeam(Service $service): void
    {
        if (! $service->activeTeams()->exists()) {
            throw new InvalidArgumentException("Layanan [{$service->name}] belum memiliki penugasan Unit Kerja aktif.");
        }
    }
}
