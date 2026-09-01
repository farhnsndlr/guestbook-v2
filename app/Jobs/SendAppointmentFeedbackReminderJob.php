<?php

namespace App\Jobs;

use App\Enums\AppointmentStatus;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendAppointmentFeedbackReminderJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public Appointment $appointment
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        DB::transaction(function () {
            /** @var Appointment|null $lockedAppointment */
            $lockedAppointment = Appointment::where('id', $this->appointment->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedAppointment) {
                return;
            }

            // Prevent sending if already sent or if appointment is no longer Completed
            if ($lockedAppointment->feedback_reminder_sent_at !== null) {
                return;
            }

            if ($lockedAppointment->status !== AppointmentStatus::COMPLETED->value) {
                return;
            }

            $visitor = $lockedAppointment->visitor;
            $visitorEmail = $visitor?->user?->email ?? $visitor?->email;

            if (empty($visitorEmail)) {
                $lockedAppointment->update(['feedback_reminder_sent_at' => now()]);

                return;
            }

            $visitorName = $visitor?->name ?? 'Pengunjung';
            $serviceName = $lockedAppointment->service?->name ?? '-';
            $staffName = $lockedAppointment->staff?->name ?? 'Petugas Layanan';
            $completedAt = $lockedAppointment->completed_at ?? now();
            $completedAtFormatted = $completedAt->setTimezone(config('app.timezone') ?: 'Asia/Jakarta')->translatedFormat('l, d F Y · H:i').' WIB';

            // If visitor is registered user with account, direct to feedback index / visitor feedback page;
            // otherwise direct to public token feedback page.
            $url = ($visitor && $visitor->user_id !== null)
                ? route('feedback.index')
                : route('public.feedback.show', $lockedAppointment->ensureFeedbackToken());

            $title = 'Bagaimana Pengalaman Anda di Portal Layanan Ditdaya?';
            $message = "Halo {$visitorName},\n\nPertemuan Anda dengan {$staffName} untuk {$serviceName} telah selesai.\n\nKami ingin mengetahui pengalaman Anda selama menggunakan layanan kami.\n\nFeedback Anda sangat berharga untuk meningkatkan kualitas pelayanan kami.";

            $details = [
                'Pengunjung' => $visitorName,
                'Layanan' => $serviceName,
                'Pegawai' => $staffName,
                'Waktu Selesai' => $completedAtFormatted,
            ];

            try {
                Mail::to($visitorEmail)->send(new NotificationMail(
                    title: $title,
                    message: $message,
                    url: $url,
                    buttonText: 'Berikan Feedback',
                    details: $details,
                ));
            } catch (\Throwable $e) {
                Log::error("Failed to send appointment feedback reminder email for appointment {$lockedAppointment->id}: {$e->getMessage()}");
            }

            $lockedAppointment->update(['feedback_reminder_sent_at' => now()]);
        });
    }
}
