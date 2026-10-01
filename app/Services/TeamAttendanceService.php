<?php

namespace App\Services;

use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TeamAttendanceService
{
    public function __construct(private readonly ServiceAvailabilityService $availability) {}

    public function recordAttendance(Team $team, string $date, string $status, User $actor, ?string $notes = null): TeamAttendance
    {
        Validator::make(['attendance_date' => $date, 'status' => $status, 'notes' => $notes], [
            'attendance_date' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(['present', 'absent'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ])->validate();
        Gate::forUser($actor)->authorize('recordDate', [TeamAttendance::class, $date]);

        return DB::transaction(function () use ($team, $date, $status, $actor, $notes): TeamAttendance {
            $locked = $this->availability->lockTeams([$team->id])->first();
            if (! $locked || ! $locked->is_active || $locked->trashed()) {
                throw ValidationException::withMessages(['team_id' => 'Unit kerja harus aktif.']);
            }

            $attendance = TeamAttendance::query()->firstOrCreate([
                'team_id' => $locked->id,
                'attendance_date' => $date,
            ], ['status' => $status, 'notes' => $notes, 'recorded_by' => $actor->id, 'recorded_at' => now()]);

            $payload = [];
            if ($attendance->status !== $status) {
                $payload['status'] = $status;
                $payload['updated_by'] = $actor->id;
            }
            if ($attendance->notes !== $notes) {
                $payload['notes'] = $notes;
                $payload['updated_by'] = $actor->id;
            }
            if (! empty($payload)) {
                $attendance->update($payload);
            }

            return $attendance;
        });
    }

    /**
     * @param  array<int, string>  $teamIds
     * @return Collection<int, TeamAttendance>
     */
    public function recordBulkAttendance(array $teamIds, string $date, string $status, User $actor, ?string $notes = null): Collection
    {
        Validator::make(['team_ids' => $teamIds, 'attendance_date' => $date, 'status' => $status, 'notes' => $notes], [
            'team_ids' => ['required', 'array', 'min:1'],
            'team_ids.*' => ['uuid', 'distinct'],
            'attendance_date' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(['present', 'absent'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ])->validate();
        Gate::forUser($actor)->authorize('recordDate', [TeamAttendance::class, $date]);

        return DB::transaction(function () use ($teamIds, $date, $status, $actor, $notes): Collection {
            $locked = $this->availability->lockTeams($teamIds);
            if ($locked->count() !== count(array_unique($teamIds)) || $locked->contains(fn (Team $team) => ! $team->is_active || $team->trashed())) {
                throw ValidationException::withMessages(['team_ids' => 'Semua unit kerja harus aktif.']);
            }

            $results = collect();
            foreach ($locked as $team) {
                $attendance = TeamAttendance::query()->firstOrCreate([
                    'team_id' => $team->id,
                    'attendance_date' => $date,
                ], ['status' => $status, 'notes' => $notes, 'recorded_by' => $actor->id, 'recorded_at' => now()]);

                $payload = [];
                if ($attendance->status !== $status) {
                    $payload['status'] = $status;
                    $payload['updated_by'] = $actor->id;
                }
                if ($attendance->notes !== $notes) {
                    $payload['notes'] = $notes;
                    $payload['updated_by'] = $actor->id;
                }
                if (! empty($payload)) {
                    $attendance->update($payload);
                }
                $results->push($attendance);
            }

            return $results;
        });
    }

    public function updateAttendanceStatus(TeamAttendance $attendance, string $status, User $actor, ?string $notes = null): TeamAttendance
    {
        Gate::forUser($actor)->authorize('update', $attendance);

        return $this->recordAttendance($attendance->team, $attendance->attendance_date->toDateString(), $status, $actor, $notes);
    }

    /**
     * @param  array{date: string, search?: ?string, team_id?: ?string, service_id?: ?string, status?: ?string}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(array $filters): Collection
    {
        $date = $filters['date'];
        $status = $filters['status'] ?? null;

        return Team::query()->active()->search($filters['search'] ?? null)
            ->when($filters['team_id'] ?? null, fn (Builder $query, string $id) => $query->whereKey($id))
            ->when($filters['service_id'] ?? null, fn (Builder $query, string $id) => $query->whereHas('activeServices', fn (Builder $query) => $query->whereKey($id)))
            ->when($status === 'unrecorded', fn (Builder $query) => $query->whereDoesntHave('attendances', fn (Builder $query) => $query->where('attendance_date', $date)))
            ->when(in_array($status, ['present', 'absent'], true), fn (Builder $query) => $query->whereHas('attendances', fn (Builder $query) => $query->where('attendance_date', $date)->where('status', $status)))
            ->with(['activeServices:id,code,name', 'attendances' => fn ($query) => $query->where('attendance_date', $date)->with(['recordedBy:id,name', 'updatedBy:id,name'])])
            ->orderBy('name')->orderBy('id')->get()->map(fn (Team $team): array => [
                'id' => $team->id,
                'code' => $team->code,
                'name' => $team->name,
                'services' => $team->activeServices->map->only(['id', 'code', 'name'])->values(),
                'attendance' => $team->attendances->first(),
            ]);
    }

    /** @return array{team_count: int, present_count: int, absent_count: int, unrecorded_count: int} */
    public function summary(Collection $rows): array
    {
        return [
            'team_count' => $rows->count(),
            'present_count' => $rows->where('attendance.status', 'present')->count(),
            'absent_count' => $rows->where('attendance.status', 'absent')->count(),
            'unrecorded_count' => $rows->whereNull('attendance')->count(),
        ];
    }
}
