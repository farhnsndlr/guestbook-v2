<?php

namespace App\Notifications;

use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class PasswordChangedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public ?DateTimeInterface $changedAt = null,
    ) {
        $this->changedAt = $changedAt ?? now();
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $timezone = config('app.timezone') ?: 'Asia/Jakarta';
        $time = Carbon::parse($this->changedAt)->setTimezone($timezone);
        $formattedDate = $time->translatedFormat('d F Y, H:i').' WIB';

        return (new MailMessage)
            ->subject('Password Akun Anda Berhasil Diperbarui — Portal Layanan Ditdaya')
            ->view('emails.password-changed', [
                'user' => $notifiable,
                'changedAt' => $formattedDate,
                'loginUrl' => route('login'),
            ]);
    }
}
