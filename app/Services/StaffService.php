<?php

namespace App\Services;

use App\Models\Staff;
use App\Models\TeamMembership;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class StaffService
{
    /**
     * Get paginated staff with optional filters and sorting.
     *
     * @param  array{
     *     search?: string|null,
     *     position_id?: string|null,
     *     sort_by?: string|null,
     *     sort_direction?: string|null,
     *     is_active?: bool|string|null,
     * }  $filters
     */
    public function list(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = Staff::query()->with([
            'position:id,name',
            'services:id,name,code',
            'user:id,name,email',
            'activeTeams:id,code,name',
            'activeTeams.activeServices:id,code,name',
        ]);

        if (! empty($filters['search'])) {
            $query->search($filters['search']);
        }

        if (! empty($filters['position_id'])) {
            $query->where('position_id', $filters['position_id']);
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $isActive = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $query->where('is_active', $isActive);
            }
        }

        $allowedSorts = ['name', 'email', 'is_active', 'created_at'];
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
     *     position_id: string,
     *     name: string,
     *     email: string,
     *     phone?: string|null,
     *     is_active?: bool,
     *     team_ids?: array<int, string>,
     *     services?: array<int, string>,
     * }  $data
     */
    public function create(array $data): Staff
    {
        return DB::transaction(function () use ($data) {
            $staff = Staff::create([
                'position_id' => $data['position_id'],
                'name' => trim($data['name']),
                'email' => trim($data['email']),
                'phone' => isset($data['phone']) ? trim($data['phone']) : null,
                'is_active' => $data['is_active'] ?? true,
            ]);

            if (! empty($data['team_ids'])) {
                foreach ($data['team_ids'] as $teamId) {
                    TeamMembership::create([
                        'team_id' => $teamId,
                        'staff_id' => $staff->id,
                        'is_active' => true,
                        'joined_at' => now(),
                    ]);
                }
            }

            if (! empty($data['services'])) {
                $staff->services()->sync($data['services']);
            }

            return $staff;
        });
    }

    /**
     * Update an existing staff record.
     *
     * @param  array{
     *     position_id?: string,
     *     name?: string,
     *     email?: string,
     *     phone?: string|null,
     *     is_active?: bool,
     *     team_ids?: array<int, string>,
     *     services?: array<int, string>,
     * }  $data
     */
    public function update(Staff $staff, array $data): Staff
    {
        return DB::transaction(function () use ($staff, $data) {
            $staff->update([
                'position_id' => array_key_exists('position_id', $data)
                    ? $data['position_id']
                    : $staff->position_id,
                'name' => isset($data['name']) ? trim($data['name']) : $staff->name,
                'email' => isset($data['email']) ? trim($data['email']) : $staff->email,
                'phone' => array_key_exists('phone', $data)
                    ? ($data['phone'] !== null ? trim($data['phone']) : null)
                    : $staff->phone,
                'is_active' => $data['is_active'] ?? $staff->is_active,
            ]);

            if ($staff->user && ($staff->wasChanged('name') || $staff->wasChanged('email'))) {
                $staff->user->update([
                    'name' => $staff->name,
                    'email' => $staff->email,
                ]);
            }

            if (array_key_exists('team_ids', $data)) {
                $teamIds = $data['team_ids'] ?? [];

                $staff->teamMemberships()
                    ->where('is_active', true)
                    ->whereNotIn('team_id', $teamIds)
                    ->update([
                        'is_active' => false,
                        'is_leader' => false,
                        'left_at' => now(),
                    ]);

                foreach ($teamIds as $teamId) {
                    $membership = TeamMembership::where('staff_id', $staff->id)
                        ->where('team_id', $teamId)
                        ->first();

                    if ($membership) {
                        $membership->update([
                            'is_active' => true,
                            'left_at' => null,
                            'joined_at' => $membership->joined_at ?? now(),
                        ]);
                    } else {
                        TeamMembership::create([
                            'team_id' => $teamId,
                            'staff_id' => $staff->id,
                            'is_active' => true,
                            'joined_at' => now(),
                        ]);
                    }
                }
            }

            if (array_key_exists('services', $data)) {
                $staff->services()->sync($data['services'] ?? []);
            }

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
