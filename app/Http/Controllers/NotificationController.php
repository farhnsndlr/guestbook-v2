<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->back();
    }

    /**
     * Mark one of the authenticated user's notifications as read.
     */
    public function markRead(Request $request, DatabaseNotification $notification): RedirectResponse
    {
        $this->authorizeOwnership($request, $notification);

        $notification->markAsRead();

        if ($request->boolean('stay')) {
            return redirect()->back();
        }

        return redirect($notification->data['url'] ?? route('dashboard'));
    }

    /**
     * Delete one of the authenticated user's notifications.
     */
    public function destroy(Request $request, DatabaseNotification $notification): RedirectResponse
    {
        $this->authorizeOwnership($request, $notification);

        $notification->delete();

        return redirect()->back();
    }

    private function authorizeOwnership(Request $request, DatabaseNotification $notification): void
    {
        abort_unless(
            $notification->notifiable_type === $request->user()::class
                && (string) $notification->notifiable_id === (string) $request->user()->getKey(),
            403,
        );
    }
}
