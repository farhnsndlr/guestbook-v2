<?php

namespace App\Mail;

use App\Models\Visit;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class VisitOwnershipConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Visit $visit, public string $confirmationUrl) {}

    public function build(): static
    {
        return $this->subject('Konfirmasi akses riwayat kunjungan')
            ->view('emails.visit-ownership-confirmation');
    }
}
