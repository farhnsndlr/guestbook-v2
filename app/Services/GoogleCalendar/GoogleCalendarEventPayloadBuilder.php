<?php

namespace App\Services\GoogleCalendar;

use App\Models\Appointment;
use InvalidArgumentException;

class GoogleCalendarEventPayloadBuilder
{
    /**
     * Build the sanitized Google Calendar event payload from an appointment snapshot.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    public function build(Appointment $appointment, ?string $explicitEventId = null): array
    {
        if (! $appointment->isCalendarEligible()) {
            throw new InvalidArgumentException('Janji temu tidak memenuhi syarat integrasi Google Calendar.');
        }

        if (! $appointment->isCalendarReady()) {
            throw new InvalidArgumentException('Snapshot jadwal janji temu belum lengkap untuk pembuatan event Google Calendar.');
        }

        $serviceName = $appointment->relationLoaded('service')
            ? $appointment->service?->name
            : $appointment->service()->value('name');

        $timezone = (string) config('google-calendar.timezone', 'Asia/Jakarta');
        $attendeeEmail = (string) $appointment->getRawOriginal('calendar_attendee_email');
        $detailUrl = route('appointments.show', $appointment->id);

        $descriptionLines = [
            "Kode Pertemuan: {$appointment->id}",
            'Harap hadir tepat waktu sesuai jadwal yang telah disepakati.',
            "Detail janji temu (perlu masuk akun): {$detailUrl}",
        ];

        $payload = [
            'summary' => 'Janji Temu — '.($serviceName ?: 'Layanan'),
            'description' => implode("\n\n", $descriptionLines),
            'location' => (string) $appointment->calendar_location,
            'start' => [
                'dateTime' => $appointment->scheduled_at->toIso8601String(),
                'timeZone' => $timezone,
            ],
            'end' => [
                'dateTime' => $appointment->calendar_ends_at->toIso8601String(),
                'timeZone' => $timezone,
            ],
            'attendees' => [
                [
                    'email' => $attendeeEmail,
                ],
            ],
            'visibility' => 'private',
            'guestsCanInviteOthers' => false,
            'guestsCanModify' => false,
            'guestsCanSeeOtherGuests' => false,
        ];

        if ($explicitEventId !== null) {
            $payload['id'] = $explicitEventId;
        }

        return $payload;
    }
}
