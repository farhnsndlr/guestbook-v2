<?php

namespace App\Services;

use App\Models\Staff;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class StaffService
{
    /**
     * Get paginated staff with optional filters and sorting.
     *
     * @param  array{
     *     search?: string|null,
     *     work_unit_id?: string|null,
     *     team_id?: string|null,
     *     sort_by?: string|null,
     *     sort_direction?: string|null,
     *     is_active?: bool|string|null,
     * }  $filters
     */
    public function list(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = Staff::query()->with(['workUnit:id,code,name', 'team:id,code,name', 'position:id,code,name']);

        if (! empty($filters['search'])) {
            $query->search($filters['search']);
        }

        if (! empty($filters['work_unit_id'])) {
            $query->where('work_unit_id', $filters['work_unit_id']);
        }

        if (! empty($filters['team_id'])) {
            $query->where('team_id', $filters['team_id']);
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $isActive = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $query->where('is_active', $isActive);
            }
        }

        $allowedSorts = ['name', 'employee_number', 'email', 'is_active', 'created_at'];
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
     * Create a new staff record.
     *
     * @param  array{
     *     work_unit_id: string,
     *     team_id: string,
     *     position_id?: string|null,
     *     employee_number?: string|null,
     *     name: string,
     *     email: string,
     *     phone?: string|null,
     *     is_active?: bool,
     * }  $data
     */
    public function create(array $data): Staff
    {
        return DB::transaction(function () use ($data) {
            return Staff::create([
                'work_unit_id' => $data['work_unit_id'],
                'team_id' => $data['team_id'],
                'position_id' => $data['position_id'] ?? null,
                'employee_number' => isset($data['employee_number']) ? trim($data['employee_number']) : null,
                'name' => trim($data['name']),
                'email' => trim($data['email']),
                'phone' => isset($data['phone']) ? trim($data['phone']) : null,
                'is_active' => $data['is_active'] ?? true,
            ]);
        });
    }

    /**
     * Update an existing staff record.
     *
     * @param  array{
     *     work_unit_id?: string,
     *     team_id?: string,
     *     position_id?: string|null,
     *     employee_number?: string|null,
     *     name?: string,
     *     email?: string,
     *     phone?: string|null,
     *     is_active?: bool,
     * }  $data
     */
    public function update(Staff $staff, array $data): Staff
    {
        return DB::transaction(function () use ($staff, $data) {
            $staff->update([
                'work_unit_id' => $data['work_unit_id'] ?? $staff->work_unit_id,
                'team_id' => $data['team_id'] ?? $staff->team_id,
                'position_id' => array_key_exists('position_id', $data)
                    ? $data['position_id']
                    : $staff->position_id,
                'employee_number' => array_key_exists('employee_number', $data)
                    ? ($data['employee_number'] !== null ? trim($data['employee_number']) : null)
                    : $staff->employee_number,
                'name' => isset($data['name']) ? trim($data['name']) : $staff->name,
                'email' => isset($data['email']) ? trim($data['email']) : $staff->email,
                'phone' => array_key_exists('phone', $data)
                    ? ($data['phone'] !== null ? trim($data['phone']) : null)
                    : $staff->phone,
                'is_active' => $data['is_active'] ?? $staff->is_active,
            ]);

            return $staff->fresh();
        });
    }

    /**
     * Soft delete a staff record.
     */
    public function delete(Staff $staff): bool
    {
        return DB::transaction(function () use ($staff) {
            return (bool) $staff->delete();
        });
    }

    /**
     * Restore a soft-deleted staff record.
     */
    public function restore(Staff $staff): bool
    {
        return DB::transaction(function () use ($staff) {
            return (bool) $staff->restore();
        });
    }
}
