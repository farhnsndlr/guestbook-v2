<?php

namespace App\Services;

use App\Enums\LeadershipCorrespondenceStatus;
use App\Enums\VisitSource;
use App\Enums\VisitStatus;
use App\Models\LeadershipCorrespondence;
use App\Models\Visit;
use App\Models\VisitLog;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LeadershipWalkInReconciliationService
{
    /**
     * Find Walk-in Visit records whose linked LeadershipCorrespondence is already
     * Completed while the operational Visit status is not yet Completed.
     *
     * @return Collection<int, array{
     *     correspondence_id: string,
     *     visit_id: string,
     *     visit_status: string,
     *     correspondence_decided_at: string|null,
     *     resolved_completed_at: string|null,
     * }>
     */
    public function findOutOfSyncRecords(): Collection
    {
        return LeadershipCorrespondence::query()
            ->where('status', LeadershipCorrespondenceStatus::Completed->value)
            ->whereNotNull('visit_id')
            ->whereNull('appointment_id')
            ->whereHas('visit', function ($query): void {
                $query->where('visit_source', VisitSource::WALK_IN->value)
                    ->where('visit_status', '!=', VisitStatus::COMPLETED->value);
            })
            ->with(['visit', 'logs' => fn ($query) => $query->where('to_status', LeadershipCorrespondenceStatus::Completed->value)])
            ->get()
            ->map(function (LeadershipCorrespondence $correspondence): array {
                $resolvedCompletedAt = $this->resolveHistoricalCompletionTime($correspondence);

                return [
                    'correspondence_id' => $correspondence->id,
                    'visit_id' => $correspondence->visit->id,
                    'visit_status' => $correspondence->visit->visit_status,
                    'correspondence_decided_at' => $correspondence->decided_at?->toIso8601String(),
                    'resolved_completed_at' => $resolvedCompletedAt?->toIso8601String(),
                ];
            });
    }

    /**
     * Safely and idempotently reconcile out-of-sync Walk-in visits using actual
     * historical completion timestamps from the correspondence record.
     *
     * @return array{scanned: int, reconciled: int, skipped_missing_timestamp: int}
     */
    public function reconcile(bool $dryRun = true): array
    {
        $candidates = LeadershipCorrespondence::query()
            ->where('status', LeadershipCorrespondenceStatus::Completed->value)
            ->whereNotNull('visit_id')
            ->whereNull('appointment_id')
            ->whereHas('visit', function ($query): void {
                $query->where('visit_source', VisitSource::WALK_IN->value)
                    ->where('visit_status', '!=', VisitStatus::COMPLETED->value);
            })
            ->with(['visit', 'logs' => fn ($query) => $query->where('to_status', LeadershipCorrespondenceStatus::Completed->value)])
            ->get();

        $reconciled = 0;
        $skippedMissingTimestamp = 0;

        foreach ($candidates as $correspondence) {
            $completedAt = $this->resolveHistoricalCompletionTime($correspondence);

            if ($completedAt === null) {
                $skippedMissingTimestamp++;

                continue;
            }

            if ($dryRun) {
                $reconciled++;

                continue;
            }

            $applied = DB::transaction(function () use ($correspondence, $completedAt): bool {
                $lockedVisit = Visit::query()->lockForUpdate()->find($correspondence->visit_id);

                if (! $lockedVisit || $lockedVisit->visit_source !== VisitSource::WALK_IN->value || $lockedVisit->appointment_id !== null) {
                    return false;
                }

                if ($lockedVisit->visit_status === VisitStatus::COMPLETED->value) {
                    return false;
                }

                $previousStatus = $lockedVisit->visit_status;
                $lockedVisit->update([
                    'visit_status' => VisitStatus::COMPLETED->value,
                    'completed_at' => $lockedVisit->completed_at ?? $completedAt,
                ]);

                VisitLog::create([
                    'visit_id' => $lockedVisit->id,
                    'previous_status' => $previousStatus,
                    'new_status' => VisitStatus::COMPLETED->value,
                    'remarks' => "Rekonsiliasi status operasional dari korespondensi pimpinan #{$correspondence->id} yang telah selesai.",
                ]);

                return true;
            });

            if ($applied) {
                $reconciled++;
            }
        }

        return [
            'scanned' => $candidates->count(),
            'reconciled' => $reconciled,
            'skipped_missing_timestamp' => $skippedMissingTimestamp,
        ];
    }

    private function resolveHistoricalCompletionTime(LeadershipCorrespondence $correspondence): ?CarbonInterface
    {
        if ($correspondence->visit?->completed_at !== null) {
            return $correspondence->visit->completed_at;
        }

        if ($correspondence->decided_at !== null) {
            return $correspondence->decided_at;
        }

        $completedLog = $correspondence->logs
            ->firstWhere('to_status', LeadershipCorrespondenceStatus::Completed->value);

        return $completedLog?->created_at;
    }
}
