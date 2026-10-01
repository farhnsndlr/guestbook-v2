<?php

namespace App\Services;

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

    public function visitOperationalDate(Visit $visit): string
    {
        return $visit->queue_date?->toDateString()
            ?? $this->operationalDate($visit->arrived_at ?? $visit->created_at);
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

        return Team::withTrashed()->whereKey(array_values(array_unique($teamIds)))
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
        return $this->presentTeams($date)->whereKey($team->id)
            ->whereHas('activeServices', fn (Builder $query) => $query->whereKey($serviceId))->exists();
    }

    public function isTeamAvailableForVisit(Team $team, Visit $visit): bool
    {
        return $this->isAvailableForService($team, $visit->service_id, $this->visitOperationalDate($visit));
    }

    /** @return Collection<int, Service> */
    public function getAvailableServices(DateTimeInterface|string|null $date = null): Collection
    {
        return Service::query()->active()->whereHas('activeTeams', fn (Builder $query) => $query
            ->whereHas('attendances', fn (Builder $query) => $query
                ->where('attendance_date', $this->operationalDate($date))->where('status', 'present')))
            ->orderBy('name')->get();
    }

    /** @return Builder<Team> */
    private function presentTeams(DateTimeInterface|string|null $date): Builder
    {
        return Team::query()->active()->whereHas('attendances', fn (Builder $query) => $query
            ->where('attendance_date', $this->operationalDate($date))->where('status', 'present'));
    }
}
