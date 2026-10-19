<?php

namespace App\Services;

use App\Models\Team;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class TeamService
{
    /** @param array{search?:?string,sort_by?:?string,sort_direction?:?string,is_active?:bool|string|null} $filters */
    public function list(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = Team::query()
            ->withCount([
                'memberships as active_members_count' => fn ($query) => $query->where('is_active', true),
                'services as active_services_count' => fn ($query) => $query->where('team_service.is_active', true),
            ])
            ->with([
                'leader' => fn ($query) => $query->select('staff.id', 'staff.name'),
                'activeStaff' => fn ($query) => $query->orderBy('name')->select('staff.id', 'staff.name', 'staff.email'),
            ]);

        if (! empty($filters['search'])) {
            $query->search($filters['search']);
        }
        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $isActive = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $query->where('is_active', $isActive);
            }
        }

        $sortBy = in_array($filters['sort_by'] ?? null, ['name', 'code', 'is_active', 'created_at'], true) ? $filters['sort_by'] : 'name';
        $sortDirection = strtolower($filters['sort_direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        return $query->orderBy($sortBy, $sortDirection)->orderBy('id')->paginate($perPage)->withQueryString();
    }

    public function delete(Team $team): bool
    {
        return DB::transaction(function () use ($team): bool {
            $team = Team::query()->whereKey($team->id)->lockForUpdate()->firstOrFail();

            return (bool) $team->delete();
        });
    }

    public function restore(Team $team): bool
    {
        return DB::transaction(fn (): bool => (bool) $team->restore());
    }
}
