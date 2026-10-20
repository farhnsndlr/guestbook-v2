<?php

namespace App\Services;

use App\Enums\ServiceWorkflowType;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Team;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

class ServiceAvailabilityService
{
    public function operationalDate(DateTimeInterface|string|null $date = null): string
    {
        return CarbonImmutable::parse($date, 'Asia/Jakarta')->setTimezone('Asia/Jakarta')->toDateString();
    }

    public function hasIssuedTicket(Visit $visit): bool
    {
        return $visit->ticket_number !== null || $visit->queue_date !== null;
    }

    public function visitOperationalDate(Visit $visit): string
    {
        if ($this->hasIssuedTicket($visit)) {
            return $visit->queue_date instanceof DateTimeInterface
                ? $visit->queue_date->toDateString()
                : $this->operationalDate($visit->queue_date);
        }

        // Untuk walk-in tanpa nomor yang masih menunggu assignment, gunakan tanggal operasional pemrosesan
        return $this->operationalDate();
    }

    public function appointmentOperationalDate(Appointment $appointment): string
    {
        return $this->operationalDate($appointment->queue_date ?? $appointment->scheduled_at);
    }

    /**
     * Caller must hold transaction through availability check and assignment write.
     * Lock all candidate IDs together before locking visits or attendance rows.
     *
     * @param  list<string>  $teamIds
     * @return Collection<int, Team>
     */
    public function lockTeams(array $teamIds): Collection
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Team locks require an active transaction.');
        }

        $ids = array_values(array_unique(array_filter($teamIds)));
        if (empty($ids)) {
            return new Collection;
        }

        return Team::withTrashed()->whereKey($ids)
            ->orderBy('id')->lockForUpdate()->get();
    }

    public function isTeamPresent(Team $team, DateTimeInterface|string|null $date = null): bool
    {
        return $this->presentTeams($date)->whereKey($team->id)->exists();
    }

    /** @return Collection<int, Team> */
    public function getAvailableTeams(DateTimeInterface|string|null $date = null, ?string $serviceId = null): Collection
    {
        return $this->presentTeams($date)
            ->whereHas('activeServices', fn (Builder $query) => $query->when($serviceId, fn (Builder $query) => $query->whereKey($serviceId)))
            ->orderBy('name')->orderBy('id')->get();
    }

    public function isAvailableForService(Team $team, string $serviceId, DateTimeInterface|string|null $date = null): bool
    {
        $service = Service::find($serviceId);
        if ($service && $this->isLeadershipCorrespondence($service)) {
            return $this->isServiceAvailable($service, $date);
        }

        return $this->presentTeams($date)->whereKey($team->id)
            ->whereHas('activeServices', fn (Builder $query) => $query->whereKey($serviceId))->exists();
    }

    public function isTeamAvailableForVisit(Team $team, Visit $visit): bool
    {
        if ($visit->service && $this->isLeadershipCorrespondence($visit->service)) {
            return $this->isServiceAvailable($visit->service, $this->visitOperationalDate($visit));
        }

        return $this->isAvailableForService($team, $visit->service_id, $this->visitOperationalDate($visit));
    }

    public function isServiceAvailable(Service $service, DateTimeInterface|string|null $date = null): bool
    {
        if ($this->isLeadershipCorrespondence($service)) {
            $leadershipAvailability = app(LeadershipServiceAvailabilityService::class);

            return $date === null
                ? $leadershipAvailability->isActiveToday()
                : $leadershipAvailability->isServiceActive($this->operationalDate($date));
        }

        return $this->getAvailableServices($date)->contains('id', $service->id);
    }

    /** @return Collection<int, Service> */
    public function getAvailableServices(DateTimeInterface|string|null $date = null): Collection
    {
        $operationalDate = $this->operationalDate($date);

        $regularServices = Service::query()->active()->where(function (Builder $query) {
            $query->where('workflow_type', '!=', ServiceWorkflowType::LeadershipCorrespondence)
                ->orWhereNull('workflow_type');
        })->where(function (Builder $query) {
            $query->whereNotIn('code', ['KORESPONDENSI-PIMPINAN', 'leadership-correspondence']);
        })->whereHas('activeTeams', fn (Builder $query) => $query
            ->whereHas('attendances', fn (Builder $query) => $query
                ->where('attendance_date', $operationalDate)->where('status', 'present')))
            ->orderBy('name')->get();

        $leadershipAvailability = app(LeadershipServiceAvailabilityService::class);
        $isLeadershipActive = $date === null
            ? $leadershipAvailability->isActiveToday()
            : $leadershipAvailability->isServiceActive($operationalDate);

        if ($isLeadershipActive) {
            $leadershipServices = Service::query()->active()->where(function (Builder $query) {
                $query->where('workflow_type', ServiceWorkflowType::LeadershipCorrespondence)
                    ->orWhereIn('code', ['KORESPONDENSI-PIMPINAN', 'leadership-correspondence']);
            })->orderBy('name')->get();

            if ($leadershipServices->isEmpty()) {
                $ensuredService = $leadershipAvailability->ensureMasterService();
                $leadershipServices = Service::query()->whereKey($ensuredService->id)->get();
            }

            return $regularServices->concat($leadershipServices)->sortBy('name')->values();
        }

        return $regularServices;
    }

    public function isLeadershipCorrespondence(Service $service): bool
    {
        $workflowType = $service->relationLoaded('workflow_type') || array_key_exists('workflow_type', $service->getAttributes())
            ? $service->workflow_type
            : null;

        return $workflowType === ServiceWorkflowType::LeadershipCorrespondence
            || strcasecmp($service->code, 'KORESPONDENSI-PIMPINAN') === 0
            || strcasecmp($service->code, 'leadership-correspondence') === 0;
    }

    /** @return Builder<Team> */
    private function presentTeams(DateTimeInterface|string|null $date): Builder
    {
        return Team::query()->active()->whereHas('attendances', fn (Builder $query) => $query
            ->where('attendance_date', $this->operationalDate($date))->where('status', 'present'));
    }
}
