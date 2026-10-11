<?php

namespace App\Services\GoogleCalendar;

use App\Enums\GoogleCalendarGatewayStatus;
use App\Enums\GoogleCalendarOutboxOperation;
use App\Enums\GoogleCalendarOutboxStatus;
use App\Enums\GoogleCalendarSyncStatus;
use App\Models\AppointmentGoogleCalendarMapping;
use App\Models\GoogleCalendarOutboxItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GoogleCalendarOutboxWorker
{
    public const DEFAULT_LEASE_SECONDS = 120;

    public const MAX_ATTEMPTS = 5;

    public function __construct(
        protected GoogleCalendarGateway $gateway,
    ) {}

    /**
     * Atomically claim the next eligible outbox item.
     * Eligible:
     * 1. Status 'pending' with available_at <= now
     * 2. Status 'failed' with available_at <= now and attempts < MAX_ATTEMPTS
     * 3. Status 'processing' with lease_expires_at <= now (expired lease recovery)
     */
    public function claimNextEligible(int $leaseSeconds = self::DEFAULT_LEASE_SECONDS): ?GoogleCalendarOutboxItem
    {
        $now = Carbon::now();
        $claimToken = Str::random(40);
        $leaseExpiresAt = $now->copy()->addSeconds($leaseSeconds);

        return DB::transaction(function () use ($now, $claimToken, $leaseExpiresAt) {
            $candidate = GoogleCalendarOutboxItem::query()
                ->where(function ($query) use ($now) {
                    $query->where(function ($q) use ($now) {
                        $q->whereIn('status', [GoogleCalendarOutboxStatus::Pending, GoogleCalendarOutboxStatus::Failed])
                            ->where('available_at', '<=', $now);
                    })->orWhere(function ($q) use ($now) {
                        $q->where('status', GoogleCalendarOutboxStatus::Processing)
                            ->where('lease_expires_at', '<=', $now);
                    });
                })
                ->orderBy('available_at', 'asc')
                ->lockForUpdate()
                ->first();

            if (! $candidate) {
                return null;
            }

            $currentGeneration = $candidate->claim_generation;

            $updated = GoogleCalendarOutboxItem::query()
                ->where('id', $candidate->id)
                ->where('claim_generation', $currentGeneration)
                ->update([
                    'status' => GoogleCalendarOutboxStatus::Processing,
                    'claim_token' => $claimToken,
                    'lease_expires_at' => $leaseExpiresAt,
                    'claim_generation' => $currentGeneration + 1,
                    'attempts' => $candidate->attempts + 1,
                    'updated_at' => $now,
                ]);

            if ($updated === 0) {
                return null;
            }

            return $candidate->fresh();
        });
    }

    /**
     * Process a claimed outbox item with strict fencing validation.
     */
    public function process(GoogleCalendarOutboxItem $item): bool
    {
        $claimToken = $item->claim_token;
        $claimGeneration = $item->claim_generation;

        if (empty($claimToken) || $claimGeneration <= 0) {
            return false;
        }

        // Pre-flight check: Verify claim is still valid before calling gateway
        if (! $this->isClaimValid($item->id, $claimToken, $claimGeneration)) {
            Log::info("Pre-flight fencing aborted: claim invalid for outbox item {$item->id}");

            return false;
        }

        $payload = $item->payload;
        $eventId = (string) ($payload['event_id'] ?? '');

        if (empty($eventId)) {
            $this->finalizePermanentFailure($item->id, $claimToken, $claimGeneration, 'invalid_payload', 'Payload outbox tidak memiliki event_id.');

            return false;
        }

        // Execute via gateway
        $result = match ($item->operation) {
            GoogleCalendarOutboxOperation::Upsert => $this->executeUpsert($eventId, $payload),
            GoogleCalendarOutboxOperation::Cancel => $this->gateway->deleteEvent($eventId),
        };

        return $this->handleGatewayResult($item, $result, $claimToken, $claimGeneration);
    }

    /**
     * Verify whether the local claim is still active and has not been superseded or expired.
     */
    public function isClaimValid(string $itemId, string $claimToken, int $claimGeneration): bool
    {
        return GoogleCalendarOutboxItem::query()
            ->where('id', $itemId)
            ->where('status', GoogleCalendarOutboxStatus::Processing)
            ->where('claim_token', $claimToken)
            ->where('claim_generation', $claimGeneration)
            ->where('lease_expires_at', '>', Carbon::now())
            ->exists();
    }

    protected function executeUpsert(string $eventId, array $payload): GoogleCalendarGatewayResult
    {
        $getEvent = $this->gateway->getEvent($eventId);

        if ($getEvent->status === GoogleCalendarGatewayStatus::Success) {
            $etag = $getEvent->data['etag'] ?? null;

            return $this->gateway->patchEvent($eventId, $payload, $etag);
        }

        if ($getEvent->status === GoogleCalendarGatewayStatus::NotFound) {
            return $this->gateway->createEvent($eventId, $payload);
        }

        return $getEvent;
    }

    protected function handleGatewayResult(
        GoogleCalendarOutboxItem $item,
        GoogleCalendarGatewayResult $result,
        string $claimToken,
        int $claimGeneration,
    ): bool {
        // Post-execution fencing check: only commit if claim is STILL owned
        return DB::transaction(function () use ($item, $result, $claimToken, $claimGeneration) {
            $current = GoogleCalendarOutboxItem::query()
                ->where('id', $item->id)
                ->lockForUpdate()
                ->first();

            if (! $current
                || $current->status !== GoogleCalendarOutboxStatus::Processing
                || $current->claim_token !== $claimToken
                || $current->claim_generation !== $claimGeneration) {
                Log::warning("Post-execution fencing rejected stale worker commit for outbox item {$item->id}");

                return false;
            }

            if ($result->isSuccess()) {
                $this->commitSuccess($current, $item, $result);

                return true;
            }

            $this->classifyAndScheduleRetry($current, $item, $result);

            return false;
        });
    }

    protected function commitSuccess(
        GoogleCalendarOutboxItem $current,
        GoogleCalendarOutboxItem $item,
        GoogleCalendarGatewayResult $result,
    ): void {
        $now = Carbon::now();

        $current->update([
            'status' => GoogleCalendarOutboxStatus::Completed,
            'processed_at' => $now,
            'claim_token' => null,
            'lease_expires_at' => null,
            'last_error_code' => null,
            'last_error_message' => null,
        ]);

        $mapping = AppointmentGoogleCalendarMapping::query()
            ->where('appointment_id', $item->appointment_id)
            ->first();

        if ($mapping) {
            $mapping->update([
                'sync_status' => $item->operation === GoogleCalendarOutboxOperation::Cancel
                    ? GoogleCalendarSyncStatus::Cancelled
                    : GoogleCalendarSyncStatus::Synced,
                'last_synced_at' => $now,
                'last_error_code' => null,
                'last_error_message' => null,
            ]);
        }
    }

    protected function classifyAndScheduleRetry(
        GoogleCalendarOutboxItem $current,
        GoogleCalendarOutboxItem $item,
        GoogleCalendarGatewayResult $result,
    ): void {
        $now = Carbon::now();
        $errorCode = $result->errorCode ?? 'unknown_error';
        $errorMessage = $result->message ?? 'Terjadi kesalahan pada Google Calendar.';

        if ($result->status === GoogleCalendarGatewayStatus::ReconnectRequired) {
            // Reconnect required: stop infinite retry immediately
            $current->update([
                'status' => GoogleCalendarOutboxStatus::Failed,
                'processed_at' => $now,
                'claim_token' => null,
                'lease_expires_at' => null,
                'last_error_code' => $errorCode,
                'last_error_message' => $errorMessage,
            ]);

            $this->updateMappingError($item->appointment_id, $errorCode, $errorMessage);

            return;
        }

        if ($result->status === GoogleCalendarGatewayStatus::PermanentFailure) {
            // Permanent failure: no retry
            $current->update([
                'status' => GoogleCalendarOutboxStatus::Failed,
                'processed_at' => $now,
                'claim_token' => null,
                'lease_expires_at' => null,
                'last_error_code' => $errorCode,
                'last_error_message' => $errorMessage,
            ]);

            $this->updateMappingError($item->appointment_id, $errorCode, $errorMessage);

            return;
        }

        // Transient failure or unknown mutation: exponential backoff retry with jitter
        if ($current->attempts >= self::MAX_ATTEMPTS) {
            $current->update([
                'status' => GoogleCalendarOutboxStatus::Dead,
                'processed_at' => $now,
                'claim_token' => null,
                'lease_expires_at' => null,
                'last_error_code' => 'max_attempts_exceeded',
                'last_error_message' => "Batas maksimal percobaan ({self::MAX_ATTEMPTS}) tercapai: {$errorMessage}",
            ]);

            $this->updateMappingError($item->appointment_id, 'max_attempts_exceeded', $errorMessage);

            return;
        }

        $backoffSeconds = (int) min(3600, pow(2, $current->attempts) * 10 + rand(1, 5));
        $nextAvailableAt = $now->copy()->addSeconds($backoffSeconds);

        $current->update([
            'status' => GoogleCalendarOutboxStatus::Pending,
            'available_at' => $nextAvailableAt,
            'claim_token' => null,
            'lease_expires_at' => null,
            'last_error_code' => $errorCode,
            'last_error_message' => $errorMessage,
        ]);

        $this->updateMappingError($item->appointment_id, $errorCode, $errorMessage);
    }

    protected function finalizePermanentFailure(
        string $itemId,
        string $claimToken,
        int $claimGeneration,
        string $code,
        string $message,
    ): void {
        GoogleCalendarOutboxItem::query()
            ->where('id', $itemId)
            ->where('claim_token', $claimToken)
            ->where('claim_generation', $claimGeneration)
            ->update([
                'status' => GoogleCalendarOutboxStatus::Failed,
                'processed_at' => Carbon::now(),
                'claim_token' => null,
                'lease_expires_at' => null,
                'last_error_code' => $code,
                'last_error_message' => $message,
            ]);
    }

    protected function updateMappingError(string $appointmentId, string $errorCode, string $errorMessage): void
    {
        AppointmentGoogleCalendarMapping::query()
            ->where('appointment_id', $appointmentId)
            ->update([
                'sync_status' => GoogleCalendarSyncStatus::Failed,
                'last_error_code' => $errorCode,
                'last_error_message' => $errorMessage,
            ]);
    }
}
