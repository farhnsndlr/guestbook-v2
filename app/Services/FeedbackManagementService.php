<?php

namespace App\Services;

use App\Models\Feedback;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class FeedbackManagementService
{
    public function list(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = Feedback::query()->with(['visit.visitor:id,name', 'visit.staff:id,name', 'visit.service:id,name']);

        // Staff are scoped to feedback for visits assigned to their own Staff profile.
        if (isset($filters['staff_id'])) {
            if ($filters['staff_id'] === 'none') {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereHas('visit', fn ($q) => $q->where('staff_id', $filters['staff_id']));
            }
        }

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
    public function submit(Visit $visit, int $rating, ?string $comment, mixed $user = null): Feedback
    {
        if ($visit->visit_status !== 'Completed') {
            throw new \InvalidArgumentException('Feedback hanya dapat diberikan untuk kunjungan yang telah selesai.');
        }

        if ($visit->feedback()->exists()) {
            throw new \InvalidArgumentException('Feedback sudah pernah diberikan untuk kunjungan ini.');
        }

        // Registered Visitors can only submit feedback on their own visits
        if ($user && $user instanceof User && $user->hasRole('Registered Visitor')) {
            if (! $visit->visitor || $visit->visitor->user_id !== $user->id) {
                throw new \InvalidArgumentException('Anda hanya dapat memberikan feedback untuk kunjungan Anda sendiri.');
            }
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

    /**
     * Submit public feedback for a visit (unauthenticated walk-in visitor).
     *
     * @throws \InvalidArgumentException
     */
    public function submitPublic(Visit $visit, int $rating, ?string $comment): Feedback
    {
        return $this->submit($visit, $rating, $comment, null);
    }

    /**
     * Find a visit by its unique feedback token.
     */
    public function findByToken(string $token): ?Visit
    {
        if (trim($token) === '') {
            return null;
        }

        return Visit::where('feedback_token', trim($token))->first();
    }

    public function delete(Feedback $feedback): bool
    {
        return DB::transaction(fn () => (bool) $feedback->delete());
    }

    /**
     * Get completed visits belonging to a visitor that do not yet have feedback.
     */
    public function eligibleVisits(Visitor $visitor): Collection
    {
        return Visit::query()
            ->where('visitor_id', $visitor->id)
            ->where('visit_status', 'Completed')
            ->whereDoesntHave('feedback')
            ->with(['service:id,name', 'staff:id,name'])
            ->latest('completed_at')
            ->get(['id', 'service_id', 'staff_id', 'completed_at', 'visit_status']);
    }
}
