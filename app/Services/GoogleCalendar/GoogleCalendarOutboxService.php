<?php

namespace App\Services\GoogleCalendar;

use App\Enums\GoogleCalendarOutboxOperation;
use App\Enums\GoogleCalendarOutboxStatus;
use App\Enums\GoogleCalendarSyncStatus;
use App\Models\Appointment;
use App\Models\AppointmentGoogleCalendarMapping;
use App\Models\GoogleCalendarOutboxItem;
use Illuminate\Support\Carbon;

class GoogleCalendarOutboxService
{
    public function __construct(
        private GoogleCalendarEventPayloadBuilder $payloadBuilder,
    ) {}

    /**
     * Record an upsert (create or update) operation in the outbox.
     */
    public function queueUpsert(Appointment $appointment): ?GoogleCalendarOutboxItem
    {
        if (! $appointment->isCalendarEligible() || ! $appointment->isCalendarReady()) {
            return null;
        }

        $calendarId = config('google-calendar.calendar_id') ?: 'primary';
        $eventId = GoogleCalendarEventId::generate($appointment->id);

        $mapping = AppointmentGoogleCalendarMapping::firstOrCreate(
            ['appointment_id' => $appointment->id],
            [
                'calendar_id' => $calendarId,
                'google_event_id' => $eventId,
                'sync_status' => GoogleCalendarSyncStatus::Pending,
            ]
        );

        if ($mapping->google_event_id !== $eventId || $mapping->calendar_id !== $calendarId) {
            $mapping->update([
                'calendar_id' => $calendarId,
                'google_event_id' => $eventId,
                'sync_status' => GoogleCalendarSyncStatus::Pending,
            ]);
        }

        $rawPayload = $this->payloadBuilder->build($appointment, $eventId);

        // Allowlist strictly sanitized payload
        $allowlistPayload = [
            'event_id' => $eventId,
            'calendar_id' => $calendarId,
            'summary' => $rawPayload['summary'],
            'description' => $rawPayload['description'],
            'location' => $rawPayload['location'],
            'start' => $rawPayload['start'],
            'end' => $rawPayload['end'],
            'attendees' => $rawPayload['attendees'],
            'scheduled_at' => $appointment->scheduled_at?->toIso8601String(),
            'calendar_ends_at' => $appointment->calendar_ends_at?->toIso8601String(),
            'calendar_duration_minutes' => $appointment->calendar_duration_minutes,
        ];

        // Idempotency key covers operation + appointment id + scheduled timestamp + staff + attendee signature + assignment revision + director revision
        $version = $appointment->scheduled_at?->timestamp ?? 0;
        $staffSignature = (string) ($appointment->staff_id ?? 'nostaff');
        $attendeeEmails = collect($allowlistPayload['attendees'])->pluck('email')->sort()->values()->implode(',');
        $attendeeHash = substr(md5($attendeeEmails), 0, 8);
        $assignmentVersion = (int) ($appointment->assignmentHistories()->max('id') ?? $appointment->assigned_at?->timestamp ?? 0);
        $correspondence = $appointment->relationLoaded('leadershipCorrespondence')
            ? $appointment->leadershipCorrespondence
            : $appointment->leadershipCorrespondence()->first();
        $directorVersion = (int) ($correspondence?->logs()->max('id') ?? $correspondence?->updated_at?->timestamp ?? 0);
        $idempotencyKey = "upsert:{$appointment->id}:{$version}:{$staffSignature}:{$attendeeHash}:{$assignmentVersion}:{$directorVersion}";

        // Mark previous pending/failed/processing upsert items as superseded first
        GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
            ->whereIn('status', [GoogleCalendarOutboxStatus::Pending, GoogleCalendarOutboxStatus::Failed, GoogleCalendarOutboxStatus::Processing])
            ->where('operation', GoogleCalendarOutboxOperation::Upsert)
            ->where('idempotency_key', '!=', $idempotencyKey)
            ->update([
                'status' => GoogleCalendarOutboxStatus::Superseded,
                'claim_token' => null,
            ]);

        return GoogleCalendarOutboxItem::firstOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'appointment_id' => $appointment->id,
                'operation' => GoogleCalendarOutboxOperation::Upsert,
                'status' => GoogleCalendarOutboxStatus::Pending,
                'payload' => $allowlistPayload,
                'attempts' => 0,
                'available_at' => Carbon::now(),
            ]
        );
    }

    /**
     * Record a cancellation operation in the outbox.
     */
    public function queueCancel(Appointment $appointment): ?GoogleCalendarOutboxItem
    {
        $mapping = AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->first();
        if (! $mapping && ! $appointment->isCalendarEligible()) {
            return null;
        }

        $calendarId = $mapping?->calendar_id ?: (config('google-calendar.calendar_id') ?: 'primary');
        $eventId = $mapping?->google_event_id ?: GoogleCalendarEventId::generate($appointment->id);

        if (! $mapping) {
            $mapping = AppointmentGoogleCalendarMapping::create([
                'appointment_id' => $appointment->id,
                'calendar_id' => $calendarId,
                'google_event_id' => $eventId,
                'sync_status' => GoogleCalendarSyncStatus::Pending,
            ]);
        }

        $idempotencyKey = "cancel:{$appointment->id}";

        // Supersede any pending/failed/processing upserts first
        GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
            ->whereIn('status', [GoogleCalendarOutboxStatus::Pending, GoogleCalendarOutboxStatus::Failed, GoogleCalendarOutboxStatus::Processing])
            ->where('idempotency_key', '!=', $idempotencyKey)
            ->update([
                'status' => GoogleCalendarOutboxStatus::Superseded,
                'claim_token' => null,
            ]);

        $allowlistPayload = [
            'event_id' => $eventId,
            'calendar_id' => $calendarId,
            'reason' => 'cancelled',
        ];

        return GoogleCalendarOutboxItem::firstOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'appointment_id' => $appointment->id,
                'operation' => GoogleCalendarOutboxOperation::Cancel,
                'status' => GoogleCalendarOutboxStatus::Pending,
                'payload' => $allowlistPayload,
                'attempts' => 0,
                'available_at' => Carbon::now(),
            ]
        );
    }
}
