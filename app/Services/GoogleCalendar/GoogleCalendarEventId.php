<?php

namespace App\Services\GoogleCalendar;

class GoogleCalendarEventId
{
    /**
     * Generate a deterministic Google Calendar Event ID based on appointment UUID and stable namespace.
     */
    public static function generate(string $appointmentId, ?string $namespace = null): string
    {
        $namespace = $namespace ?? (string) config('google-calendar.event_id_namespace', 'guestbook_default');
        $nsHash = substr(hash('sha256', $namespace), 0, 10);
        $cleanUuid = preg_replace('/[^0-9a-v]/', '', strtolower(str_replace('-', '', $appointmentId)));

        if (strlen((string) $cleanUuid) < 16) {
            $cleanUuid = substr(hash('sha256', $appointmentId), 0, 32);
        }

        $id = $nsHash.$cleanUuid;

        return substr($id, 0, 1024);
    }

    /**
     * Check whether an Event ID strictly adheres to Google Calendar requirements (base32hex lowercase, 5-1024 chars).
     */
    public static function isValid(string $id): bool
    {
        $len = strlen($id);
        if ($len < 5 || $len > 1024) {
            return false;
        }

        return (bool) preg_match('/^[0-9a-v]+$/', $id);
    }
}
