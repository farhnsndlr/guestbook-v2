<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Creates database notifications (Laravel's database channel) for internal
 * staff and front office accounts, plus an email copy of each notification for staff.
 *
 * In-app notifications require a linked account; email uses Staff::resolveEmail().
 * The email leg must never break the creation flow:
 * an SMTP failure is logged and the stored DB notification is still returned.
 */
class NotificationService
{
    public const TYPE_APPOINTMENT_CREATED = 'appointment.created';

    public const TYPE_APPOINTMENT_DISPOSED = 'appointment.disposed';

    public const TYPE_VISIT_CREATED = 'visit.created';

    public const TYPE_MEETING_ASSIGNED = 'meeting.assigned';

    public const TYPE_MEETING_UNASSIGNED = 'meeting.unassigned';

    /**
     * Mark the authenticated user's unread notifications read when they point
     * at a specific record URL (e.g. a workflow action taken on that record).
     * Ownership is enforced: only the user's own notifications are touched.
     */
    public function markRelatedRead(User $user, string $recordUrl): void
    {
        $user->unreadNotifications()
            ->where('data->url', $recordUrl)
            ->get()
            ->each->markAsRead();
    }

    /**
     * Notify the user account linked to a Staff profile.
     *
     * @param  array<string, string>|null  $details
     */
    public function notifyStaff(
        Staff $staff,
        string $type,
        string $title,
        string $message,
        string $url,
        ?string $buttonText = 'Buka di Aplikasi',
        ?array $details = null,
    ): ?DatabaseNotification {
        $user = $staff->user;
        $effectiveEmail = $staff->resolveEmail();

        $databaseNotification = null;
        if ($user) {
            $notification = $this->createDatabaseNotification($type, $title, $message, $url);
            $user->notify($notification);

            $databaseNotification = $user
                ->notifications()
                ->where('type', $type)
                ->latest('id')
                ->first();
        }

        if (filled($effectiveEmail) && filter_var($effectiveEmail, FILTER_VALIDATE_EMAIL) !== false) {
            $this->dispatchEmailToAddress(
                $effectiveEmail,
                $user?->id,
                $type,
                $title,
                $message,
                $url,
                $buttonText,
                $details,
            );
        } else {
            Log::info('staff notification email skipped', ['type' => $type, 'staff_id' => $staff->id, 'reason' => 'invalid_effective_email']);
        }

        return $databaseNotification;
    }

    /**
     * Notify all Front Office users of a new walk-in visit in-app.
     */
    public function notifyFrontOffice(Visit $visit): void
    {
        $visitor = $visit->visitor;
        $title = 'Kunjungan Langsung Baru';
        $message = "{$visitor?->name} telah membuat kunjungan langsung.";
        $url = route('visits.show', $visit);

        $frontOfficeUsers = User::role(RoleName::FRONT_OFFICE->value)->get();

        foreach ($frontOfficeUsers as $user) {
            $user->notify($this->createDatabaseNotification(
                self::TYPE_VISIT_CREATED,
                $title,
                $message,
                $url,
            ));
        }
    }

    /**
     * Notify the walk-in visit's assigned staff (in-app and email).
     */
    public function notifyWalkInStaff(Visit $visit): ?DatabaseNotification
    {
        $staff = $visit->staff;
        if (! $staff) {
            return null;
        }

        $visitor = $visit->visitor;
        $dateFormatted = $visit->created_at
            ? $visit->created_at->translatedFormat('l, d F Y, H:i').' WIB'
            : now()->translatedFormat('l, d F Y, H:i').' WIB';

        $details = [
            'Pengunjung' => $visitor?->name ?? 'Pengunjung',
            'Instansi' => $visitor?->institution_name ?: ($visit->institution_name ?: 'Umum / Mandiri'),
            'Layanan' => $visit->service?->name ?? '-',
            'Waktu Kunjungan' => $dateFormatted,
            'Keperluan' => $visit->notes ?: '-',
        ];

        $staff->loadMissing('user');
        $staffUser = $staff->user;
        $isSecretaryRecipient = $staffUser !== null
            && $staffUser->hasRole(RoleName::LEADERSHIP_SECRETARY->value)
            && ! $staffUser->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);
        $visit->loadMissing('leadershipCorrespondence');
        $url = ($isSecretaryRecipient && $visit->leadershipCorrespondence !== null && $staffUser->can('view', $visit->leadershipCorrespondence))
            ? route('leadership-correspondences.show', $visit->leadershipCorrespondence)
            : route('visits.show', $visit);

        return $this->notifyStaff(
            $staff,
            self::TYPE_VISIT_CREATED,
            'Kunjungan Baru untuk Anda',
            "{$visitor?->name} telah membuat kunjungan langsung dan menunggu proses pelayanan.",
            $url,
            'Lihat Detail Kunjungan',
            $details,
        );
    }

    /**
     * Handle all notifications for a newly created walk-in visit.
     */
    public function notifyNewWalkInVisit(Visit $visit): void
    {
        $visit->loadMissing(['visitor', 'staff.user', 'service']);

        $this->notifyFrontOffice($visit);
        $this->notifyWalkInStaff($visit);
    }

    /**
     * Notify every Administrator and Front Office account (in-app and email)
     * that a new appointment has just been registered. Fired once, right after
     * the appointment commits, regardless of how far away the schedule is.
     */
    public function notifyNewAppointment(Appointment $appointment): void
    {
        $appointment->loadMissing(['visitor', 'service']);

        $serviceName = $appointment->service->name;
        $visitorName = $appointment->visitor->name;
        $scheduledAt = $appointment->scheduled_at->timezone('Asia/Jakarta');
        $createdAt = $appointment->created_at?->timezone('Asia/Jakarta');

        $title = 'Janji Temu Baru';
        $message = "Janji temu baru dari {$visitorName} untuk layanan {$serviceName} pada {$scheduledAt->translatedFormat('d F Y')} pukul {$scheduledAt->format('H:i')} WIB.";
        $url = route('appointments.show', $appointment);
        $emailSubject = "{$title} — {$serviceName}";

        $details = [
            'Pengunjung' => $visitorName,
            'Layanan' => $serviceName,
            'Jadwal Pertemuan' => $scheduledAt->translatedFormat('l, d F Y, H:i').' WIB',
        ];

        if ($createdAt) {
            $details['Waktu Pendaftaran'] = $createdAt->translatedFormat('l, d F Y, H:i').' WIB';
        }

        if (filled($appointment->ticket_number)) {
            $details['Nomor Antrean'] = $appointment->ticket_number;
        }

        $recipients = User::role([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value])->get();

        foreach ($recipients as $user) {
            $user->notify($this->createDatabaseNotification(
                self::TYPE_APPOINTMENT_CREATED,
                $title,
                $message,
                $url,
            ));

            if (filled($user->email) && filter_var($user->email, FILTER_VALIDATE_EMAIL) !== false) {
                $this->dispatchEmailToAddress(
                    $user->email,
                    $user->id,
                    self::TYPE_APPOINTMENT_CREATED,
                    $emailSubject,
                    $message,
                    $url,
                    'Lihat Detail Janji Temu',
                    $details,
                );
            }
        }
    }

    /**
     * Create a database notification instance.
     */
    protected function createDatabaseNotification(
        string $type,
        string $title,
        string $message,
        string $url,
    ): Notification {
        return new class($type, $title, $message, $url) extends Notification
        {
            public function __construct(
                private string $type,
                private string $title,
                private string $message,
                private string $url,
            ) {}

            public function via(object $notifiable): array
            {
                return ['database'];
            }

            public function databaseType(object $notifiable): string
            {
                return $this->type;
            }

            public function toArray(object $notifiable): array
            {
                return [
                    'title' => $this->title,
                    'message' => $this->message,
                    'url' => $this->url,
                ];
            }
        };
    }

    /**
     * Send the email copy. Guarded so a mail failure never surfaces as a 500
     * after the operational record has committed; the failure is logged.
     *
     * @param  array<string, string>|null  $details
     */
    protected function dispatchEmail(
        User $user,
        string $type,
        string $title,
        string $message,
        string $url,
        ?string $buttonText = 'Buka di Aplikasi',
        ?array $details = null,
    ): void {
        $this->dispatchEmailToAddress(
            $user->email,
            $user->id,
            $type,
            $title,
            $message,
            $url,
            $buttonText,
            $details,
        );
    }

    /**
     * Send email directly to an effective address.
     *
     * @param  array<string, string>|null  $details
     */
    protected function dispatchEmailToAddress(
        string $email,
        ?int $userId,
        string $type,
        string $title,
        string $message,
        string $url,
        ?string $buttonText = 'Buka di Aplikasi',
        ?array $details = null,
    ): void {
        try {
            $mail = new NotificationMail(
                title: $title,
                message: $message,
                url: $url,
                buttonText: $buttonText,
                details: $details,
            );
            $mail->to($email);
            $mail->subject($title);

            Mail::send($mail);
        } catch (\Throwable $e) {
            Log::warning('mail notification failed', [
                'type' => $type,
                'user_id' => $userId,
                'exception' => $e::class,
            ]);
        }
    }
}
