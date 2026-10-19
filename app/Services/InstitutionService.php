<?php

namespace App\Services;

use App\Models\Institution;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InstitutionService
{
    /**
     * Search institutions with ranking:
     * 1. Exact match
     * 2. Prefix match
     * 3. Substring match
     * Case-insensitive, space-normalized.
     *
     * @return Collection<int, Institution>
     */
    public function search(?string $query, int $limit = 20): Collection
    {
        $normalized = Institution::normalize((string) $query);

        if ($normalized === '') {
            return Institution::query()
                ->active()
                ->orderBy('name')
                ->limit($limit)
                ->get(['id', 'name']);
        }

        $escaped = addcslashes($normalized, '%_\\');

        return Institution::query()
            ->active()
            ->where('normalized_name', 'like', "%{$escaped}%")
            ->orderByRaw(
                'CASE WHEN normalized_name = ? THEN 1 WHEN normalized_name LIKE ? THEN 2 ELSE 3 END ASC, name ASC',
                [$normalized, "{$escaped}%"]
            )
            ->limit($limit)
            ->get(['id', 'name']);
    }

    /**
     * Find similar institutions to suggest when user enters a name.
     *
     * @return Collection<int, Institution>
     */
    public function findSuggestions(string $name, int $limit = 3): Collection
    {
        $normalized = Institution::normalize($name);

        if ($normalized === '') {
            return collect();
        }

        $escaped = addcslashes($normalized, '%_\\');

        return Institution::query()
            ->active()
            ->where('normalized_name', 'like', "%{$escaped}%")
            ->orderByRaw(
                'CASE WHEN normalized_name = ? THEN 1 WHEN normalized_name LIKE ? THEN 2 ELSE 3 END ASC, name ASC',
                [$normalized, "{$escaped}%"]
            )
            ->limit($limit)
            ->get(['id', 'name']);
    }

    /**
     * Create or retrieve an institution safely under concurrency.
     *
     * @return array{institution: Institution, was_created: bool, suggestion: ?Institution}
     */
    public function createOrFind(string $name): array
    {
        $cleanName = Institution::cleanName($name);

        if ($cleanName === '') {
            throw ValidationException::withMessages([
                'name' => 'Nama instansi wajib diisi dan tidak boleh hanya berisi spasi.',
            ]);
        }

        $normalized = Institution::normalize($cleanName);

        return DB::transaction(function () use ($cleanName, $normalized) {
            $existing = Institution::where('normalized_name', $normalized)->first();

            if ($existing) {
                if (! $existing->is_active) {
                    $existing->update(['is_active' => true]);
                }

                return [
                    'institution' => $existing,
                    'was_created' => false,
                    'suggestion' => $existing,
                ];
            }

            try {
                $institution = Institution::create([
                    'name' => $cleanName,
                    'normalized_name' => $normalized,
                    'is_active' => true,
                ]);

                return [
                    'institution' => $institution,
                    'was_created' => true,
                    'suggestion' => null,
                ];
            } catch (UniqueConstraintViolationException) {
                $existing = Institution::where('normalized_name', $normalized)->lockForUpdate()->firstOrFail();

                return [
                    'institution' => $existing,
                    'was_created' => false,
                    'suggestion' => $existing,
                ];
            }
        }, 3);
    }
}
