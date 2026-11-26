<?php

namespace App\Services\GoogleCalendar;

use App\Enums\GoogleCalendarGatewayStatus;
use App\Enums\GoogleCalendarOutboxStatus;
use App\Enums\GoogleCalendarSyncStatus;
use App\Models\Appointment;
use App\Models\AppointmentGoogleCalendarMapping;
use App\Models\GoogleCalendarOutboxItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GoogleCalendarReconciliationService
{
    public function __construct(
        protected GoogleCalendarGateway $gateway,
        protected GoogleCalendarOutboxService $outboxService,
    ) {}

    /**
     * Reconcile mappings with provider state chunk-by-chunk.
     */
    public function reconcile(int $chunkSize = 50): GoogleCalendarReconciliationReport
    {
        $report = new GoogleCalendarReconciliationReport(
            startedAt: Carbon::now()->toIso8601String()
        );

        Log::info('Google Calendar reconciliation started', ['started_at' => $report->startedAt]);

        AppointmentGoogleCalendarMapping::query()
            ->with(['appointment.service', 'appointment.visitor.user', 'appointment.staff.user', 'appointment.leadershipCorrespondence'])
            ->chunkById($chunkSize, function ($mappings) use ($report) {
                foreach ($mappings as $mapping) {
                    $report->checkedCount++;

                    $status = $this->reconcileMapping($mapping, $report);
                    if ($status === 'reconnect_required') {
                        // Stop further provider processing on reconnect required
                        return false;
                    }
                }

                return true;
            });

        $report->finishedAt = Carbon::now()->toIso8601String();
        Log::info('Google Calendar reconciliation finished', $report->toArray());

        return $report;
    }

    /**
     * Reconcile an individual mapping.
     * Returns: 'consistent' | 'drift_recovered' | 'skipped' | 'reconnect_required' | 'error'
     */
    public function reconcileMapping(
        AppointmentGoogleCalendarMapping $mapping,
        GoogleCalendarReconciliationReport $report,
    ): string {
        $appointment = $mapping->appointment;

        if (! $appointment) {
            $report->consistentCount++;

            return 'skipped';
        }

        // 1. Guard against active worker processing
        $hasActiveLease = GoogleCalendarOutboxItem::query()
            ->where('appointment_id', $appointment->id)
            ->where('status', GoogleCalendarOutboxStatus::Processing)
            ->where('lease_expires_at', '>', Carbon::now())
            ->exists();

        if ($hasActiveLease) {
            $report->consistentCount++;

            return 'skipped';
        }

        $eventId = (string) $mapping->google_event_id;
        if (empty($eventId)) {
            $eventId = GoogleCalendarEventId::generate($appointment->id);
            $mapping->update(['google_event_id' => $eventId]);
        }

        // 2. Query provider state via gateway
        $providerResult = $this->gateway->getEvent($eventId);

        if ($providerResult->status === GoogleCalendarGatewayStatus::ReconnectRequired) {
            $report->driftCount++;
            $report->reconnectRequiredCount++;
            $report->errors[] = "Mapping {$mapping->id}: {$providerResult->errorCode}";

            return 'reconnect_required';
        }

        if ($providerResult->status === GoogleCalendarGatewayStatus::TransientFailure) {
            $report->transientErrorCount++;
            $report->errors[] = "Mapping {$mapping->id}: {$providerResult->errorCode}";

            return 'error';
        }

        if ($providerResult->status === GoogleCalendarGatewayStatus::PermanentFailure) {
            $report->permanentErrorCount++;
            $report->errors[] = "Mapping {$mapping->id}: {$providerResult->errorCode}";

            return 'error';
        }

        $eventExists = $providerResult->status === GoogleCalendarGatewayStatus::Success;
        $isCancelledOnGoogle = $eventExists && (($providerResult->data['status'] ?? '') === 'cancelled');

        $isAppointmentActive = $this->isCalendarActiveState($appointment);
        $isAppointmentCancelled = in_array($appointment->status, ['Cancelled', 'Rejected'], true);

        // Case A: Local Approved, but Google missing or marked cancelled
        if ($isAppointmentActive && (! $eventExists || $isCancelledOnGoogle)) {
            $report->driftCount++;

            return $this->recoverMissingApprovedEvent($appointment, $mapping, $report);
        }

        // Case B: Local Cancelled, but Google event still active and uncancelled
        if ($isAppointmentCancelled && $eventExists && ! $isCancelledOnGoogle) {
            $report->driftCount++;

            return $this->recoverDanglingCancelledEvent($appointment, $mapping, $report);
        }

        // Case C: Consistent state
        $report->consistentCount++;
        if ($isAppointmentActive && $eventExists && ! $isCancelledOnGoogle && $mapping->sync_status !== GoogleCalendarSyncStatus::Synced) {
            $mapping->update([
                'sync_status' => GoogleCalendarSyncStatus::Synced,
                'last_error_code' => null,
                'last_error_message' => null,
            ]);
        } elseif ($isAppointmentCancelled && (! $eventExists || $isCancelledOnGoogle) && $mapping->sync_status !== GoogleCalendarSyncStatus::Cancelled) {
            $mapping->update([
                'sync_status' => GoogleCalendarSyncStatus::Cancelled,
                'last_error_code' => null,
                'last_error_message' => null,
            ]);
        }

        return 'consistent';
    }

    private function isCalendarActiveState(Appointment $appointment): bool
    {
        if ($appointment->status === 'Approved') {
            return true;
        }

        return $appointment->status === 'Pending'
            && $appointment->isLeadershipCorrespondenceService()
            && filled($appointment->staff_id)
            && $appointment->assigned_at !== null;
    }

    protected function recoverMissingApprovedEvent(
        Appointment $appointment,
        AppointmentGoogleCalendarMapping $mapping,
        GoogleCalendarReconciliationReport $report,
    ): string {
        return DB::transaction(function () use ($appointment, $mapping, $report) {
            // Lock appointment and ensure state hasn't changed
            $locked = Appointment::query()->lockForUpdate()->find($appointment->id);
            if (! $locked || ! $this->isCalendarActiveState($locked) || ! $locked->isCalendarEligible()) {
                return 'skipped';
            }

            $locked->ensureCalendarSnapshot();
            $locked->refreshLeadershipAttendeeSnapshot();
            $item = $this->outboxService->queueUpsert(
                $locked->fresh(['service', 'visitor.user', 'staff.user', 'leadershipCorrespondence'])
            );
            if ($item) {
                $report->outboxScheduledCount++;
                $mapping->update([
                    'sync_status' => GoogleCalendarSyncStatus::Pending,
                ]);

                return 'drift_recovered';
            }

            return 'skipped';
        });
    }

    protected function recoverDanglingCancelledEvent(
        Appointment $appointment,
        AppointmentGoogleCalendarMapping $mapping,
        GoogleCalendarReconciliationReport $report,
    ): string {
        return DB::transaction(function () use ($appointment, $mapping, $report) {
            $locked = Appointment::query()->lockForUpdate()->find($appointment->id);
            if (! $locked || ! in_array($locked->status, ['Cancelled', 'Rejected'], true)) {
                return 'skipped';
            }

            $item = $this->outboxService->queueCancel($locked);
            if ($item) {
                $report->outboxScheduledCount++;
                $mapping->update([
                    'sync_status' => GoogleCalendarSyncStatus::Pending,
                ]);

                return 'drift_recovered';
            }

            return 'skipped';
        });
    }
}
