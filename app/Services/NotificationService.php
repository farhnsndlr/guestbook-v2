<?php

namespace App\Services;

use App\Mail\NotificationMail;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Creates database notifications (Laravel's database channel) for internal
 * staff accounts, plus an email copy of each notification.
 *
 * Notifications are only meaningful for Staff whose account is linked to a
 * Staff profile; unlinked staff (no user account) are skipped rather than
 * failing the create flow. The email leg must never break the creation flow:
 * an SMTP failure is logged and the stored DB notification is still returned.
 */
class NotificationService
{
    public const TYPE_APPOINTMENT_CREATED = 'appointment.created';

    public const TYPE_VISIT_CREATED = 'visit.created';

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
        if (! $user) {
            return null;
        }

        $notification = new class($type, $title, $message, $url) extends Notification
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

        // The database notification is written first, unguarded: a failure here
        // is a real data problem and must surface. It runs after the record
        // transaction has already committed, so it never rolls back the record.
        $user->notify($notification);

        // Mail delivery must never break the creation flow or roll back an
        // already-committed record. Only the SMTP leg is guarded; a sandbox
        // outage is logged and the stored notification is still returned.
        $this->dispatchEmail($user, $type, $title, $message, $url, $buttonText, $details);

        return $user
            ->notifications()
            ->where('type', $type)
            ->latest('id')
            ->first();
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
        try {
            $mail = new NotificationMail(
                title: $title,
                message: $message,
                url: $url,
                buttonText: $buttonText,
                details: $details,
            );
            $mail->to($user->email);
            $mail->subject($title);

            Mail::send($mail);
        } catch (\Throwable $e) {
            Log::warning('mail notification failed', [
                'type' => $type,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
