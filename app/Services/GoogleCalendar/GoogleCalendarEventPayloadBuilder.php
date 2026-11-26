<?php

namespace App\Services\GoogleCalendar;

use App\Models\Appointment;
use InvalidArgumentException;

class GoogleCalendarEventPayloadBuilder
{
    public const DEFAULT_LOCATION = 'Gedung D Lantai 5, Jalan Jenderal Sudirman Pintu Satu, Senayan, Jakarta Pusat 10270';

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
        $detailUrl = route('appointments.show', $appointment->id);

        $descriptionLines = [
            'Nomor Tiket: '.(filled($appointment->ticket_number) ? $appointment->ticket_number : 'Belum tersedia'),
            'Harap hadir tepat waktu sesuai jadwal yang telah disepakati.',
            "Detail janji temu (perlu masuk akun): {$detailUrl}",
        ];

        // Calendar attendees: regular services invite assigned PIC only (GC-6.3);
        // Korespondensi Pimpinan invites valid visitor, active assigned SEKPRI PIC, and optional director.
        $attendees = [];
        $registeredEmails = [];

        $appointment->loadMissing('service');
        $isLeadership = $appointment->service?->isLeadershipCorrespondence() ?? false;

        if ($isLeadership) {
            $appointment->loadMissing(['visitor.user:id,email', 'leadershipCorrespondence']);

            $visitorEmail = $appointment->getRawOriginal('calendar_attendee_email')
                ?: $appointment->visitor?->contact_email;
            $this->addUniqueAttendee($attendees, $registeredEmails, is_string($visitorEmail) ? $visitorEmail : null);

            if (filled($appointment->staff_id) && $appointment->assigned_at !== null) {
                $activeStaff = $appointment->staff()->with('user:id,email')->first();
                if ($activeStaff && $activeStaff->is_active) {
                    $this->addUniqueAttendee($attendees, $registeredEmails, $activeStaff->resolveEmail());
                }
            }

            $this->addUniqueAttendee($attendees, $registeredEmails, $appointment->resolveDirectorEmail());
        } else {
            // ponytail: GC-6.3 temporarily disables visitor invitations by operator decision; restore this block when approved.
            // Visitor email validation and snapshots remain in the approval workflow.
            // $attendeeEmail = (string) $appointment->getRawOriginal('calendar_attendee_email');
            // $cleanVisitorEmail = filter_var(trim($attendeeEmail), FILTER_VALIDATE_EMAIL);
            // if ($cleanVisitorEmail !== false) {
            //     $lower = strtolower($cleanVisitorEmail);
            //     $attendees[] = ['email' => $cleanVisitorEmail];
            //     $registeredEmails[$lower] = true;
            // }
            $staff = $appointment->relationLoaded('staff')
                ? $appointment->staff
                : $appointment->staff()->with('user:id,email')->first();

            if ($staff) {
                $this->addUniqueAttendee($attendees, $registeredEmails, $staff->resolveEmail());
            }
        }

        $payload = [
            'summary' => 'Janji Temu — '.($serviceName ?: 'Layanan'),
            'description' => implode("\n\n", $descriptionLines),
            'location' => self::DEFAULT_LOCATION,
            'start' => [
                'dateTime' => $appointment->scheduled_at->toIso8601String(),
                'timeZone' => $timezone,
            ],
            'end' => [
                'dateTime' => $appointment->calendar_ends_at->toIso8601String(),
                'timeZone' => $timezone,
            ],
            'attendees' => $attendees,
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

    /**
     * Add a validated email address once (case-insensitively) to the attendee list.
     *
     * @param  list<array{email: string}>  $attendees
     * @param  array<string, true>  $registeredEmails
     */
    private function addUniqueAttendee(array &$attendees, array &$registeredEmails, ?string $email): void
    {
        if (! filled($email)) {
            return;
        }

        $clean = filter_var(trim($email), FILTER_VALIDATE_EMAIL);
        if ($clean === false) {
            return;
        }

        $lower = strtolower($clean);
        if (isset($registeredEmails[$lower])) {
            return;
        }

        $attendees[] = ['email' => $clean];
        $registeredEmails[$lower] = true;
    }
}
