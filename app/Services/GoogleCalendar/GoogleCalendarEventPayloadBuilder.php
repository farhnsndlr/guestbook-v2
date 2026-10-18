<?php

namespace App\Services\GoogleCalendar;

use App\Enums\ServiceWorkflowType;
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

        // Calendar attendees: assigned PIC or destination director only.
        $attendees = [];
        $registeredEmails = [];

        // ponytail: GC-6.3 temporarily disables visitor invitations by operator decision; restore this block when approved.
        // Visitor email validation and snapshots remain in the approval workflow.
        // $attendeeEmail = (string) $appointment->getRawOriginal('calendar_attendee_email');
        // $cleanVisitorEmail = filter_var(trim($attendeeEmail), FILTER_VALIDATE_EMAIL);
        // if ($cleanVisitorEmail !== false) {
        //     $lower = strtolower($cleanVisitorEmail);
        //     $attendees[] = ['email' => $cleanVisitorEmail];
        //     $registeredEmails[$lower] = true;
        // }

        $isLeadership = $appointment->relationLoaded('service')
            ? $appointment->service?->isLeadershipCorrespondence()
            : ($appointment->service()->value('workflow_type') === ServiceWorkflowType::LeadershipCorrespondence->value);

        if ($isLeadership) {
            $directorEmail = $appointment->resolveDirectorEmail();
            if ($directorEmail !== null) {
                $lowerDirector = strtolower($directorEmail);
                if (! isset($registeredEmails[$lowerDirector])) {
                    $attendees[] = ['email' => $directorEmail];
                    $registeredEmails[$lowerDirector] = true;
                }
            }
        } else {
            $staff = $appointment->relationLoaded('staff')
                ? $appointment->staff
                : $appointment->staff()->with('user:id,email')->first();

            if ($staff) {
                $staffEmail = $staff->resolveEmail();
                if ($staffEmail !== null) {
                    $lowerStaff = strtolower($staffEmail);
                    if (! isset($registeredEmails[$lowerStaff])) {
                        $attendees[] = ['email' => $staffEmail];
                        $registeredEmails[$lowerStaff] = true;
                    }
                }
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
}
