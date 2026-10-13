<?php

namespace App\Services;

use App\Models\Visit;
use App\Models\VisitLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class VisitWorkflowService
{
    public function __construct(private MeetingAssignmentService $assignments, private ServiceAvailabilityService $availability) {}

    /**
     * New walk-in flow maps Created to waiting verification, Verified to waiting
     * service, In Service to active service, and Completed to finished. Legacy
     * Checked-in and Waiting records remain valid starting points for service.
     */
    protected array $transitions = [
        'Created' => 'Verified',
        'Verified' => 'In Service',
        'Checked-in' => 'In Service',
        'Waiting' => 'In Service',
        'In Service' => 'Completed',
    ];

    /**
     * Verify the visit (document verification complete).
     */
    public function verify(Visit $visit, ?string $remarks = null, mixed $actor = null): void
    {
        DB::transaction(function () use ($visit, $remarks, $actor) {
            $lockedVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            $this->assignments->guardCompleteAssignment($lockedVisit);
            $this->guardAssignmentLetter($lockedVisit);
            $this->transitionTo($lockedVisit, 'Verified', $remarks, $actor);
        }, 3);
    }

    /**
     * Start the service/meeting.
     */
    public function startService(Visit $visit, ?string $remarks = null, mixed $actor = null): void
    {
        DB::transaction(function () use ($visit, $remarks, $actor) {
            $lockedVisit = $this->assignments->lockVisit($visit);
            $this->assignments->guardCompleteAssignment($lockedVisit);

            if (! in_array($lockedVisit->visit_status, ['Verified', 'Checked-in', 'Waiting'], true)) {
                throw new \InvalidArgumentException('Kunjungan harus diverifikasi sebelum pelayanan dimulai.');
            }

            if ($lockedVisit->team_id !== null && ! $this->availability->isTeamAvailableForVisit($lockedVisit->team, $lockedVisit)) {
                throw new \InvalidArgumentException('Tim tidak tersedia pada tanggal kunjungan.');
            }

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
            $lockedVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);
            $this->assignments->guardCompleteAssignment($lockedVisit);
            $lockedVisit->update(['completed_at' => now()]);
            $this->transitionTo($lockedVisit, 'Completed', $remarks, $actor);
        });
    }

    /**
     * Guard that assignment letter relation and physical file exist and are valid.
     */
    protected function guardAssignmentLetter(Visit $visit): void
    {
        $letter = $visit->assignmentLetter()->whereNull('deleted_at')->first();

        if (! $letter) {
            throw new \InvalidArgumentException('Surat tugas belum tersedia.');
        }

        if ($letter->assignable_type !== $visit->getMorphClass() || $letter->assignable_id !== $visit->id) {
            throw new \InvalidArgumentException('Surat tugas tidak terhubung dengan record yang benar.');
        }

        if (blank($letter->file_path)) {
            throw new \InvalidArgumentException('Berkas surat tugas tidak ditemukan atau tidak dapat diverifikasi.');
        }

        if (! Storage::disk('assignment-letters')->exists($letter->file_path)) {
            throw new \InvalidArgumentException('Berkas surat tugas tidak ditemukan atau tidak dapat diverifikasi.');
        }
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
