<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

/**
 * Reusable mailable for internal staff notifications.
 *
 * Renders a single HTML email from a title/message/url triple. One class for
 * every notification type keeps the mail layer thin; the notification itself
 * owns the wording.
 */
class NotificationMail extends Mailable
{
    public function __construct(
        public string $title,
        public string $message,
        public string $url,
    ) {}

    public function build(): static
    {
        return $this->view('emails.notification')
            ->with([
                'title' => $this->title,
                'body' => $this->message,
                'url' => $this->url,
            ]);
    }
}
