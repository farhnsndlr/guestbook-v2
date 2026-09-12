<?php

namespace App\Services;

use App\Models\Visit;
use App\Models\VisitLog;
use Illuminate\Support\Facades\DB;

class VisitWorkflowService
{
    public function __construct(private VisitQueueService $visitQueueService) {}

    /**
     * Valid next status from each current status.
     */
    protected array $transitions = [
        'Created' => 'Verified',
        'Verified' => 'Checked-in',
        'Checked-in' => 'Waiting',
        'Waiting' => 'In Service',
        'In Service' => 'Completed',
    ];

    /**
     * Verify the visit (document verification complete).
     */
    public function verify(Visit $visit, ?string $remarks = null, mixed $actor = null): void
    {
        $this->transitionTo($visit, 'Verified', $remarks, $actor);
    }

    /**
     * Check in the visitor (arrived).
     */
    public function checkIn(Visit $visit, ?string $remarks = null, mixed $actor = null): void
    {
        DB::transaction(function () use ($visit, $remarks, $actor) {
            $visit->update(['arrived_at' => now()]);
            $this->transitionTo($visit, 'Checked-in', $remarks, $actor);
        });
    }

    /**
     * Set visitor to waiting for staff.
     */
    public function waiting(Visit $visit, ?string $remarks = null, mixed $actor = null): void
    {
        $this->transitionTo($visit, 'Waiting', $remarks, $actor);
    }

    /**
     * Check in and move an eligible walk-in visit to waiting in one atomic action.
     */
    public function enqueueWalkIn(Visit $visit, mixed $actor = null): Visit
    {
        return DB::transaction(function () use ($visit, $actor): Visit {
            $lockedVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);

            if ($lockedVisit->visit_status === 'Waiting' && $lockedVisit->queue_type === 'walk_in' && $lockedVisit->queue_number !== null) {
                return $lockedVisit;
            }

            if ($lockedVisit->visit_status !== 'Verified') {
                throw new \InvalidArgumentException('Kunjungan belum dapat dimasukkan ke antrean.');
            }

            $lockedVisit = $this->visitQueueService->enqueueWalkIn($lockedVisit);
            $this->checkIn($lockedVisit, 'Check-in otomatis saat pengunjung masuk antrean.', $actor);
            $this->waiting($lockedVisit, 'Pengunjung masuk antrean.', $actor);

            return $lockedVisit->refresh();
        }, 3);
    }

    /**
     * Start the service/meeting.
     */
    public function startService(Visit $visit, ?string $remarks = null, mixed $actor = null): void
    {
        DB::transaction(function () use ($visit, $remarks, $actor) {
            $lockedVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);

            if ($lockedVisit->started_at !== null) {
                throw new \InvalidArgumentException('Pertemuan sudah pernah dimulai.');
            }

            $lockedVisit->update(['started_at' => now()]);
            $this->transitionTo($lockedVisit, 'In Service', $remarks, $actor);
        });
    }

    /**
     * Complete the visit.
     */
    public function complete(Visit $visit, ?string $remarks = null, mixed $actor = null): void
    {
        DB::transaction(function () use ($visit, $remarks, $actor) {
            $visit->update(['completed_at' => now()]);
            $this->transitionTo($visit, 'Completed', $remarks, $actor);
        });
    }

    /**
     * Atomic transition with validation and logging.
     *
     * @throws \InvalidArgumentException
     */
    protected function transitionTo(Visit $visit, string $newStatus, ?string $remarks, mixed $actor): void
    {
        $expectedNext = $this->transitions[$visit->visit_status] ?? null;
        $currentStatus = $visit->visit_status;

        if ($expectedNext !== $newStatus) {
            $labelCurrent = VisitStatusLabel::get($currentStatus);
            $labelNew = VisitStatusLabel::get($newStatus);
            $labelExpected = VisitStatusLabel::get($expectedNext);

            throw new \InvalidArgumentException(
                $expectedNext === null
                    ? "Status '{$labelCurrent}' adalah status akhir. Tidak dapat bertransisi ke '{$labelNew}'."
                    : "Transisi dari '{$labelCurrent}' ke '{$labelNew}' tidak diizinkan. Status selanjutnya: '{$labelExpected}'."
            );
        }

        DB::transaction(function () use ($visit, $newStatus, $remarks, $actor, $currentStatus) {
            $visit->update(['visit_status' => $newStatus]);

            VisitLog::create([
                'visit_id' => $visit->id,
                'previous_status' => $currentStatus,
                'new_status' => $newStatus,
                'remarks' => $remarks,
                'actor_type' => $actor ? get_class($actor) : null,
                'actor_id' => $actor ? $actor->id : null,
            ]);
        });
    }
}
