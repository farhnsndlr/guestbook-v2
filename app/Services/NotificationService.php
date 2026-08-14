<?php

namespace App\Services;

use App\Models\Staff;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;

/**
 * Creates database notifications (Laravel's database channel) for internal
 * staff accounts. Notifications are only meaningful for Staff whose account
 * is linked to a Staff profile; unlinked staff (no user account) are skipped
 * rather than failing the create flow.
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
    public function markRelatedRead(\App\Models\User $user, string $recordUrl): void
    {
        $user->unreadNotifications()
            ->where('data->url', $recordUrl)
            ->get()
            ->each->markAsRead();
    }

    /**
     * Notify the user account linked to a Staff profile.
     */
    public function notifyStaff(
        Staff $staff,
        string $type,
        string $title,
        string $message,
        string $url,
    ): ?DatabaseNotification {
        if (! $staff->user) {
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

        $staff->user->notify($notification);

        return $staff->user
            ->notifications()
            ->where('type', $type)
            ->latest('id')
            ->first();
    }
}
