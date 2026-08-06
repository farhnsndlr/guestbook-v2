<?php

namespace App\Services;

use App\Models\WorkUnit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class WorkUnitService
{
    /**
     * Get paginated work units with optional filters and sorting.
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
        $query = WorkUnit::query();

        // Search filter
        if (! empty($filters['search'])) {
            $query->search($filters['search']);
        }

        // Active status filter
        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $isActive = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $query->where('is_active', $isActive);
            }
        }

        // Sorting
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
     * Create a new work unit.
     *
     * @param  array{
     *     code: string,
     *     name: string,
     *     description?: string|null,
     *     is_active?: bool,
     * }  $data
     */
    public function create(array $data): WorkUnit
    {
        return DB::transaction(function () use ($data) {
            return WorkUnit::create([
                'code' => strtoupper(trim($data['code'])),
                'name' => trim($data['name']),
                'description' => isset($data['description']) ? trim($data['description']) : null,
                'is_active' => $data['is_active'] ?? true,
            ]);
        });
    }

    /**
     * Update an existing work unit.
     *
     * @param  array{
     *     code?: string,
     *     name?: string,
     *     description?: string|null,
     *     is_active?: bool,
     * }  $data
     */
    public function update(WorkUnit $workUnit, array $data): WorkUnit
    {
        return DB::transaction(function () use ($workUnit, $data) {
            $workUnit->update([
                'code' => isset($data['code']) ? strtoupper(trim($data['code'])) : $workUnit->code,
                'name' => isset($data['name']) ? trim($data['name']) : $workUnit->name,
                'description' => array_key_exists('description', $data)
                    ? ($data['description'] !== null ? trim($data['description']) : null)
                    : $workUnit->description,
                'is_active' => $data['is_active'] ?? $workUnit->is_active,
            ]);

            return $workUnit->fresh();
        });
    }

    /**
     * Soft delete a work unit.
     */
    public function delete(WorkUnit $workUnit): bool
    {
        return DB::transaction(function () use ($workUnit) {
            return (bool) $workUnit->delete();
        });
    }

    /**
     * Restore a soft-deleted work unit.
     */
    public function restore(WorkUnit $workUnit): bool
    {
        return DB::transaction(function () use ($workUnit) {
            return (bool) $workUnit->restore();
        });
    }
}
