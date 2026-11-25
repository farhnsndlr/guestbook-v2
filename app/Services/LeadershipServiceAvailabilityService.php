<?php

namespace App\Services;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Models\LeadershipServiceAvailability;
use App\Models\Service;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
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

        $this->ensureMasterService();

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

    /**
     * Synchronize daily Leadership Correspondence service availability when any
     * of its linked handler teams has attendance recorded or updated.
     *
     * @param  Collection<int, Team>  $teams
     */
    public function syncFromTeamAttendance(Collection $teams, string $date, User $actor): ?LeadershipServiceAvailability
    {
        if ($teams->isEmpty()) {
            return null;
        }

        $leadershipServices = Service::query()
            ->active()
            ->where(function (Builder $query): void {
                $query->where('workflow_type', ServiceWorkflowType::LeadershipCorrespondence)
                    ->orWhereIn('code', ['KORESPONDENSI-PIMPINAN', 'leadership-correspondence']);
            })
            ->with('activeTeams:id')
            ->get(['id', 'code', 'workflow_type', 'owner_team_id', 'is_active']);

        if ($leadershipServices->isEmpty()) {
            return null;
        }

        $linkedTeamIds = $leadershipServices
            ->flatMap(function (Service $service): array {
                $ids = $service->activeTeams->pluck('id')->all();

                if (is_string($service->owner_team_id) && $service->owner_team_id !== '') {
                    $ids[] = $service->owner_team_id;
                }

                return $ids;
            })
            ->unique()
            ->values();

        if ($linkedTeamIds->isEmpty() || $teams->pluck('id')->intersect($linkedTeamIds)->isEmpty()) {
            return null;
        }

        $hasPresentHandlerTeam = Team::query()
            ->active()
            ->whereIn('id', $linkedTeamIds->all())
            ->whereHas('attendances', fn (Builder $query) => $query
                ->where('attendance_date', $date)
                ->where('status', 'present'))
            ->exists();

        return DB::transaction(function () use ($actor, $date, $hasPresentHandlerTeam): LeadershipServiceAvailability {
            $existing = LeadershipServiceAvailability::query()
                ->whereDate('service_date', $date)
                ->lockForUpdate()
                ->first();

            if ($hasPresentHandlerTeam) {
                if ($existing && $existing->status === 'active') {
                    return $existing;
                }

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
            }

            if ($existing && $existing->status === 'inactive') {
                return $existing;
            }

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

    public function ensureMasterService(): Service
    {
        $existing = Service::query()
            ->where('code', 'KORESPONDENSI-PIMPINAN')
            ->orWhere('workflow_type', ServiceWorkflowType::LeadershipCorrespondence)
            ->orWhere('name', 'Korespondensi Pimpinan')
            ->first();

        if ($existing) {
            $existing->update([
                'code' => 'KORESPONDENSI-PIMPINAN',
                'name' => 'Korespondensi Pimpinan',
                'description' => 'Korespondensi dan permohonan layanan pimpinan',
                'is_active' => true,
                'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            ]);

            return $existing;
        }

        return Service::create([
            'code' => 'KORESPONDENSI-PIMPINAN',
            'name' => 'Korespondensi Pimpinan',
            'description' => 'Korespondensi dan permohonan layanan pimpinan',
            'is_active' => true,
            'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
        ]);
    }
}
