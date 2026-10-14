<?php

namespace App\Services;

use App\Enums\ServiceWorkflowType;
use App\Models\Service;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ServiceManagementService
{
    /**
     * Get paginated services with optional filters and sorting.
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
        $query = Service::query()->with([
            'activeTeams' => function ($q) {
                $q->select('teams.id', 'teams.code', 'teams.name')
                    ->with([
                        'activeStaff' => function ($sq) {
                            $sq->select('staff.id', 'staff.name', 'staff.email', 'staff.user_id')
                                ->with(['user:id,name,email']);
                        },
                    ]);
            },
        ])->withCount('staff');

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
     * Create a new service.
     *
     * @param  array{
     *     code: string,
     *     name: string,
     *     description?: string|null,
     *     queue_prefix?: string|null,
     *     workflow_type?: string|ServiceWorkflowType|null,
     *     default_duration_minutes?: int|null,
     *     is_active?: bool,
     * }  $data
     */
    public function create(array $data): Service
    {
        return DB::transaction(function () use ($data) {
            $workflowType = isset($data['workflow_type'])
                ? ($data['workflow_type'] instanceof ServiceWorkflowType
                    ? $data['workflow_type']
                    : ServiceWorkflowType::tryFrom($data['workflow_type']) ?? ServiceWorkflowType::General)
                : ServiceWorkflowType::General;

            $queuePrefix = isset($data['queue_prefix']) && trim($data['queue_prefix']) !== ''
                ? strtoupper(trim($data['queue_prefix']))
                : null;

            return Service::create([
                'code' => strtoupper(trim($data['code'])),
                'name' => trim($data['name']),
                'description' => isset($data['description']) ? trim($data['description']) : null,
                'queue_prefix' => $queuePrefix,
                'workflow_type' => $workflowType,
                'default_duration_minutes' => $data['default_duration_minutes'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ]);
        });
    }

    /**
     * Update an existing service.
     *
     * @param  array{
     *     code?: string,
     *     name?: string,
     *     description?: string|null,
     *     queue_prefix?: string|null,
     *     workflow_type?: string|ServiceWorkflowType|null,
     *     default_duration_minutes?: int|null,
     *     is_active?: bool,
     * }  $data
     */
    public function update(Service $service, array $data): Service
    {
        return DB::transaction(function () use ($service, $data) {
            $payload = [
                'code' => isset($data['code']) ? strtoupper(trim($data['code'])) : $service->code,
                'name' => isset($data['name']) ? trim($data['name']) : $service->name,
                'description' => array_key_exists('description', $data)
                    ? ($data['description'] !== null ? trim($data['description']) : null)
                    : $service->description,
                'default_duration_minutes' => array_key_exists('default_duration_minutes', $data)
                    ? $data['default_duration_minutes']
                    : $service->default_duration_minutes,
                'is_active' => $data['is_active'] ?? $service->is_active,
            ];

            if (array_key_exists('queue_prefix', $data)) {
                $payload['queue_prefix'] = $data['queue_prefix'] !== null && trim($data['queue_prefix']) !== ''
                    ? strtoupper(trim($data['queue_prefix']))
                    : null;
            }

            if (array_key_exists('workflow_type', $data)) {
                $payload['workflow_type'] = $data['workflow_type'] instanceof ServiceWorkflowType
                    ? $data['workflow_type']
                    : (ServiceWorkflowType::tryFrom($data['workflow_type'] ?? '') ?? $service->workflow_type);
            }

            $service->update($payload);

            return $service->fresh();
        });
    }

    /**
     * Soft delete a service.
     */
    public function delete(Service $service): bool
    {
        return DB::transaction(function () use ($service) {
            return (bool) $service->delete();
        });
    }

    /**
     * Restore a soft-deleted service.
     */
    public function restore(Service $service): bool
    {
        return DB::transaction(function () use ($service) {
            return (bool) $service->restore();
        });
    }
}
