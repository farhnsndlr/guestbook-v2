<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

/**
 * Reusable mailable for notifications and transactional emails.
 *
 * Renders a responsive HTML email using the shared Ditdaya template.
 */
class NotificationMail extends Mailable
{
    /**
     * @param  array<string, string>|null  $details
     */
    public function __construct(
        public string $title,
        public string $message,
        public string $url,
        protected ?string $buttonText = 'Buka di Aplikasi',
        protected ?array $details = null,
        protected ?string $notice = null,
    ) {}

    public function build(): static
    {
        return $this->subject($this->title)
            ->view('emails.notification')
            ->with([
                'title' => $this->title,
                'body' => $this->message,
                'url' => $this->url,
                'buttonText' => $this->buttonText,
                'details' => $this->details,
                'notice' => $this->notice,
            ]);
    }
}
