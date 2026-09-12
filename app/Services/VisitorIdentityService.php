<?php

namespace App\Services;

use App\Models\Visitor;
use Illuminate\Database\Eloquent\Builder;

class VisitorIdentityService
{
    public function normalizeEmail(?string $email): ?string
    {
        $normalized = strtolower(trim((string) $email));

        return $normalized === '' ? null : $normalized;
    }

    public function findByEmail(?string $email, bool $withTrashed = false): ?Visitor
    {
        $normalized = $this->normalizeEmail($email);

        if ($normalized === null) {
            return null;
        }

        return Visitor::query()
            ->when($withTrashed, fn (Builder $query) => $query->withTrashed())
            ->whereRaw('LOWER(TRIM(email)) = ?', [$normalized])
            ->oldest('created_at')
            ->first();
    }
}
