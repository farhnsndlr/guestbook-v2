<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class FeedbackManagementService
{
    public function list(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = Feedback::query()->with([
            'visit.visitor:id,name',
            'visit.staff:id,name',
            'visit.service:id,name',
            'appointment.visitor:id,name',
            'appointment.staff:id,name',
            'appointment.service:id,name',
        ]);

        // Staff are scoped to feedback for visits and appointments assigned to their own Staff profile.
        if (isset($filters['staff_id'])) {
            if ($filters['staff_id'] === 'none') {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function ($q) use ($filters) {
                    $q->whereHas('visit', fn ($vq) => $vq->where('staff_id', $filters['staff_id']))
                        ->orWhereHas('appointment', fn ($aq) => $aq->where('staff_id', $filters['staff_id']));
                });
            }
        }

        if (! empty($filters['service_id'])) {
            $query->where(function ($query) use ($filters) {
                $query->whereHas('visit', fn ($visitQuery) => $visitQuery->where('service_id', $filters['service_id']))
                    ->orWhereHas('appointment', fn ($appointmentQuery) => $appointmentQuery->where('service_id', $filters['service_id']));
            });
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
        try {
            return DB::transaction(function () use ($visit, $rating, $comment, $user) {
                $lockedVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);

                if ($lockedVisit->visit_status !== 'Completed') {
                    throw new \InvalidArgumentException('Feedback hanya dapat diberikan untuk kunjungan yang telah selesai.');
                }

                if ($lockedVisit->feedback()->exists()) {
                    throw new \InvalidArgumentException('Feedback untuk kunjungan ini sudah diberikan sebelumnya.');
                }

                if ($user instanceof User && $user->hasRole('Registered Visitor')) {
                    if ($lockedVisit->visitor?->user_id !== $user->id) {
                        throw new \InvalidArgumentException('Anda hanya dapat memberikan feedback untuk kunjungan Anda sendiri.');
                    }
                }

                return Feedback::create([
                    'visit_id' => $lockedVisit->id,
                    'rating' => $rating,
                    'comment' => $comment ? trim($comment) : null,
                    'submitted_at' => now(),
                ]);
            });
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                throw new \InvalidArgumentException('Feedback untuk kunjungan ini sudah diberikan sebelumnya.', previous: $exception);
            }

            throw $exception;
        }
    }

    /**
     * Submit feedback for an appointment.
     *
     * @throws \InvalidArgumentException
     */
    public function submitAppointment(Appointment $appointment, int $rating, ?string $comment, mixed $user = null): Feedback
    {
        if ($appointment->status !== 'Completed') {
            throw new \InvalidArgumentException('Feedback hanya dapat diberikan untuk janji temu yang telah selesai.');
        }

        if ($appointment->feedback()->exists()) {
            throw new \InvalidArgumentException('Feedback sudah pernah diberikan untuk janji temu ini.');
        }

        // Registered Visitors can only submit feedback on their own appointments
        if ($user && $user instanceof User && $user->hasRole('Registered Visitor')) {
            if (! $appointment->visitor || $appointment->visitor->user_id !== $user->id) {
                throw new \InvalidArgumentException('Anda hanya dapat memberikan feedback untuk janji temu Anda sendiri.');
            }
        }

        return DB::transaction(function () use ($appointment, $rating, $comment) {
            return Feedback::create([
                'appointment_id' => $appointment->id,
                'visit_id' => null,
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

    /**
     * Find an appointment by its unique feedback token.
     */
    public function findAppointmentByToken(string $token): ?Appointment
    {
        if (trim($token) === '') {
            return null;
        }

        return Appointment::where('feedback_token', trim($token))->first();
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

    /**
     * Get completed appointments belonging to a visitor that do not yet have feedback.
     */
    public function eligibleAppointments(Visitor $visitor): Collection
    {
        return Appointment::query()
            ->where('visitor_id', $visitor->id)
            ->where('status', 'Completed')
            ->whereDoesntHave('feedback')
            ->with(['service:id,name', 'staff:id,name'])
            ->latest('completed_at')
            ->get(['id', 'service_id', 'staff_id', 'completed_at', 'status']);
    }
}
