<?php

namespace App\Services;

use App\Models\Team;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class TeamService
{
    /**
     * Get paginated teams with optional filters and sorting.
     *
     * @param  array{
     *     search?: string|null,
     *     sort_by?: string|null,
     *     sort_direction?: string|null,
     *     is_active?: bool|string|null,
     * }  $filters
     */
    public function list(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = Team::query();

        if (! empty($filters['search'])) {
            $query->search($filters['search']);
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $isActive = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $query->where('is_active', $isActive);
            }
        }

        $allowedSorts = ['name', 'code', 'is_active', 'created_at'];
        $sortBy = in_array($filters['sort_by'] ?? null, $allowedSorts, true)
            ? $filters['sort_by']
            : 'name';

        $sortDirection = strtolower($filters['sort_direction'] ?? 'asc') === 'desc'
            ? 'desc'
            : 'asc';

        $query->orderBy($sortBy, $sortDirection);

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Create a new team.
     *
     * @param  array{
     *     code: string,
     *     name: string,
     *     description?: string|null,
     *     is_active?: bool,
     * }  $data
     */
    public function create(array $data): Team
    {
        return DB::transaction(function () use ($data) {
            return Team::create([
                'code' => strtoupper(trim($data['code'])),
                'name' => trim($data['name']),
                'description' => isset($data['description']) ? trim($data['description']) : null,
                'is_active' => $data['is_active'] ?? true,
            ]);
        });
    }

    /**
     * Update an existing team.
     *
     * @param  array{
     *     code?: string,
     *     name?: string,
     *     description?: string|null,
     *     is_active?: bool,
     * }  $data
     */
    public function update(Team $team, array $data): Team
    {
        return DB::transaction(function () use ($team, $data) {
            $team->update([
                'code' => isset($data['code']) ? strtoupper(trim($data['code'])) : $team->code,
                'name' => isset($data['name']) ? trim($data['name']) : $team->name,
                'description' => array_key_exists('description', $data)
                    ? ($data['description'] !== null ? trim($data['description']) : null)
                    : $team->description,
                'is_active' => $data['is_active'] ?? $team->is_active,
            ]);

            return $team->fresh();
        });
    }

    /**
     * Soft delete a team.
     */
    public function delete(Team $team): bool
    {
        return DB::transaction(function () use ($team) {
            return (bool) $team->delete();
        });
    }

    /**
     * Restore a soft-deleted team.
     */
    public function restore(Team $team): bool
    {
        return DB::transaction(function () use ($team) {
            return (bool) $team->restore();
        });
    }
}
