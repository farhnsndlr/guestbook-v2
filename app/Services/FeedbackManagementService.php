<?php

namespace App\Services;

use App\Models\Feedback;
use App\Models\Visit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class FeedbackManagementService
{
    public function list(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = Feedback::query()->with(['visit.visitor:id,name', 'visit.staff:id,name', 'visit.service:id,name']);

        if (! empty($filters['search'])) {
            $query->search($filters['search']);
        }

        $allowedSorts = ['submitted_at', 'rating', 'created_at'];
        $sortBy = in_array($filters['sort_by'] ?? null, $allowedSorts, true) ? $filters['sort_by'] : 'submitted_at';
        $sortDirection = strtolower($filters['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sortBy, $sortDirection)->paginate($perPage)->withQueryString();
    }

    /**
     * @throws \InvalidArgumentException
     */
    public function submit(Visit $visit, int $rating, ?string $comment): Feedback
    {
        if ($visit->visit_status !== 'Completed') {
            throw new \InvalidArgumentException('Feedback hanya dapat diberikan untuk kunjungan yang telah selesai.');
        }

        if ($visit->feedback()->exists()) {
            throw new \InvalidArgumentException('Feedback sudah pernah diberikan untuk kunjungan ini.');
        }

        return DB::transaction(function () use ($visit, $rating, $comment) {
            return Feedback::create([
                'visit_id' => $visit->id,
                'rating' => $rating,
                'comment' => $comment ? trim($comment) : null,
                'submitted_at' => now(),
            ]);
        });
    }

    public function delete(Feedback $feedback): bool
    {
        return DB::transaction(fn () => (bool) $feedback->delete());
    }
}
