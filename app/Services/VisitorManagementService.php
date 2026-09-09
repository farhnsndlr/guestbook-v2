<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\DB;

class VisitorManagementService
{
    /**
     * Get paginated visitors with optional filters and sorting.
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
        $query = Visitor::query()->with(['user:id,name,email']);

        if (! empty($filters['search'])) {
            $query->search($filters['search']);
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '' && $filters['is_active'] !== null) {
            $isActive = filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $query->where('is_active', $isActive);
            }
        }

        $allowedSorts = ['name', 'identification_number', 'is_active', 'created_at'];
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
     * Strip identity fields from every visitor in a paginated result.
     *
     * Used for the directory index, where identity numbers are sensitive and
     * only rendered to VISITORS_EDIT holders. The rows keep all other columns.
     */
    public function withoutIdentityFields(LengthAwarePaginator $paginator): LengthAwarePaginator
    {
        $rows = collect($paginator->items())->map(function (Visitor $visitor) {
            $row = $visitor->toArray();
            unset($row['identification_type'], $row['identification_number']);

            return $row;
        });

        return new Paginator(
            $rows->all(),
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
            ['path' => $paginator->path(), 'query' => $paginator->getOptions()['query'] ?? []]
        );
    }

    /**
     * Create a new visitor.
     *
     * @param  array{
     *     name: string,
     *     gender?: string|null,
     *     phone: string,
     *     email?: string|null,
     *     address?: string|null,
     *     identification_type?: string|null,
     *     identification_number?: string|null,
     *     is_active?: bool,
     * }  $data
     */
    public function create(array $data): Visitor
    {
        return DB::transaction(function () use ($data) {
            return Visitor::create([
                'name' => trim($data['name']),
                'gender' => $data['gender'] ?? null,
                'phone' => trim($data['phone']),
                'email' => isset($data['email']) ? trim($data['email']) : null,
                'address' => isset($data['address']) ? trim($data['address']) : null,
                'identification_type' => $data['identification_type'] ?? null,
                'identification_number' => isset($data['identification_number']) ? trim($data['identification_number']) : null,
                'is_active' => $data['is_active'] ?? true,
            ]);
        });
    }

    /**
     * Update an existing visitor.
     *
     * @param  array{
     *     name?: string,
     *     gender?: string|null,
     *     phone?: string,
     *     email?: string|null,
     *     address?: string|null,
     *     identification_type?: string|null,
     *     identification_number?: string|null,
     *     is_active?: bool,
     * }  $data
     */
    public function update(Visitor $visitor, array $data): Visitor
    {
        return DB::transaction(function () use ($visitor, $data) {
            $visitor->update([
                'name' => isset($data['name']) ? trim($data['name']) : $visitor->name,
                'gender' => array_key_exists('gender', $data) ? $data['gender'] : $visitor->gender,
                'phone' => isset($data['phone']) ? trim($data['phone']) : $visitor->phone,
                'email' => array_key_exists('email', $data)
                    ? ($data['email'] !== null ? trim($data['email']) : null)
                    : $visitor->email,
                'address' => array_key_exists('address', $data)
                    ? ($data['address'] !== null ? trim($data['address']) : null)
                    : $visitor->address,
                'identification_type' => array_key_exists('identification_type', $data)
                    ? $data['identification_type']
                    : $visitor->identification_type,
                'identification_number' => array_key_exists('identification_number', $data)
                    ? ($data['identification_number'] !== null ? trim($data['identification_number']) : null)
                    : $visitor->identification_number,
                'is_active' => $data['is_active'] ?? $visitor->is_active,
            ]);

            if ($visitor->user && ($visitor->wasChanged('name') || $visitor->wasChanged('email'))) {
                $visitor->user->update(array_filter([
                    'name' => $visitor->name,
                    'email' => $visitor->email,
                ]));
            }

            return $visitor->fresh();
        });
    }

    /**
     * Soft delete a visitor.
     *
     * Visitors with historical appointments or visits cannot be deleted.
     *
     * @throws \InvalidArgumentException
     */
    public function delete(Visitor $visitor): bool
    {
        $hasAppointments = Appointment::where('visitor_id', $visitor->id)->exists();
        $hasVisits = Visit::where('visitor_id', $visitor->id)->exists();

        if ($hasAppointments || $hasVisits) {
            throw new \InvalidArgumentException(
                'Pengunjung tidak dapat dihapus karena masih memiliki riwayat janji temu atau kunjungan.',
            );
        }

        return DB::transaction(function () use ($visitor) {
            return (bool) $visitor->delete();
        });
    }

    /**
     * Restore a soft-deleted visitor.
     */
    public function restore(Visitor $visitor): bool
    {
        return DB::transaction(function () use ($visitor) {
            return (bool) $visitor->restore();
        });
    }
}
