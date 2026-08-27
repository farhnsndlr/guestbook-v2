<?php

namespace App\Services;

use App\Mail\NotificationMail;
use App\Models\Appointment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AppointmentReminderService
{
    public const TYPE_APPOINTMENT_REMINDER = 'appointment.reminder';

    /**
     * Send H-1 reminders for all eligible upcoming appointments.
     *
     * @return array{
     *     total: int,
     *     visitor_sent: int,
     *     staff_sent: int,
     *     visitor_skipped: int,
     *     staff_skipped: int,
     *     failed: int
     * }
     */
    public function sendReminders(?Carbon $targetDate = null): array
    {
        $timezone = config('app.timezone') ?: 'Asia/Jakarta';
        $targetDate = $targetDate ?? Carbon::today($timezone)->addDay();

        $stats = [
            'total' => 0,
            'visitor_sent' => 0,
            'staff_sent' => 0,
            'visitor_skipped' => 0,
            'staff_skipped' => 0,
            'failed' => 0,
        ];

        $appointments = Appointment::needsReminder($targetDate)
            ->with(['visitor.user', 'staff.user', 'service'])
            ->get();

        $stats['total'] = $appointments->count();

        foreach ($appointments as $appointment) {
            $this->processAppointmentReminder($appointment, $stats);
        }

        return $stats;
    }

    /**
     * Process reminder delivery for a single appointment with atomic locking and independent recipient tracking.
     *
     * @param  array{
     *     total: int,
     *     visitor_sent: int,
     *     staff_sent: int,
     *     visitor_skipped: int,
     *     staff_skipped: int,
     *     failed: int
     * }  $stats
     */
    public function processAppointmentReminder(Appointment $appointment, array &$stats): void
    {
        DB::transaction(function () use ($appointment, &$stats) {
            /** @var Appointment|null $lockedAppointment */
            $lockedAppointment = Appointment::where('id', $appointment->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedAppointment) {
                return;
            }

            // Skip if both visitor and staff reminders have already been sent/handled
            if ($lockedAppointment->visitor_reminder_sent_at !== null && $lockedAppointment->staff_reminder_sent_at !== null) {
                return;
            }

            $dateFormatted = $lockedAppointment->scheduled_at->format('d M Y');
            $timeFormatted = $lockedAppointment->scheduled_at->format('H:i');
            $serviceName = $lockedAppointment->service?->name ?? '-';
            $staffName = $lockedAppointment->staff?->name ?? 'Petugas';
            $visitorName = $lockedAppointment->visitor?->name ?? 'Pengunjung';
            $url = route('appointments.show', $lockedAppointment);

            // 1. Process Visitor Recipient
            if ($lockedAppointment->visitor_reminder_sent_at === null) {
                $visitorEmail = $lockedAppointment->visitor?->user?->email ?? $lockedAppointment->visitor?->email;

                if (empty($visitorEmail)) {
                    $lockedAppointment->update(['visitor_reminder_sent_at' => now()]);
                    $stats['visitor_skipped']++;
                } else {
                    $title = 'Pengingat Janji Temu — Besok';
                    $subject = "Pengingat Janji Temu dengan {$staffName} — Besok";
                    $body = "Halo {$visitorName},\n\n".
                        "Ini adalah pengingat bahwa Anda memiliki janji temu yang akan dilaksanakan besok.\n\n".
                        "Detail Janji Temu:\n".
                        "- Layanan: {$serviceName}\n".
                        "- Pegawai: {$staffName}\n".
                        "- Tanggal: {$dateFormatted}\n".
                        "- Waktu: {$timeFormatted}\n\n".
                        'Silakan hadir sesuai jadwal yang telah ditentukan. Terima kasih.';

                    try {
                        $mail = new NotificationMail($title, $body, $url);
                        $mail->to($visitorEmail);
                        $mail->subject($subject);

                        Mail::send($mail);

                        $lockedAppointment->update(['visitor_reminder_sent_at' => now()]);
                        $stats['visitor_sent']++;
                    } catch (\Throwable $e) {
                        Log::warning('Appointment visitor reminder mail failed', [
                            'appointment_id' => $lockedAppointment->id,
                            'recipient_email' => $visitorEmail,
                            'error' => $e->getMessage(),
                        ]);
                        $stats['failed']++;
                    }
                }
            }

            // 2. Process Staff Recipient
            if ($lockedAppointment->staff_reminder_sent_at === null) {
                $staffUser = $lockedAppointment->staff?->user;
                $staffEmail = $staffUser?->email;

                if (empty($staffEmail)) {
                    $lockedAppointment->update(['staff_reminder_sent_at' => now()]);
                    $stats['staff_skipped']++;
                } else {
                    $title = 'Pengingat Janji Temu — Besok';
                    $subject = "Pengingat Janji Temu dengan {$visitorName} — Besok";
                    $body = "Halo {$staffName},\n\n".
                        "Ini adalah pengingat bahwa Anda memiliki janji temu dengan seorang pengunjung besok.\n\n".
                        "Detail Janji Temu:\n".
                        "- Pengunjung: {$visitorName}\n".
                        "- Layanan: {$serviceName}\n".
                        "- Tanggal: {$dateFormatted}\n".
                        "- Waktu: {$timeFormatted}\n\n".
                        'Silakan mempersiapkan pertemuan sesuai jadwal. Terima kasih.';

                    try {
                        $mail = new NotificationMail($title, $body, $url);
                        $mail->to($staffEmail);
                        $mail->subject($subject);

                        Mail::send($mail);

                        $lockedAppointment->update(['staff_reminder_sent_at' => now()]);
                        $stats['staff_sent']++;
                    } catch (\Throwable $e) {
                        Log::warning('Appointment staff reminder mail failed', [
                            'appointment_id' => $lockedAppointment->id,
                            'staff_id' => $lockedAppointment->staff_id,
                            'recipient_email' => $staffEmail,
                            'error' => $e->getMessage(),
                        ]);
                        $stats['failed']++;
                    }
                }
            }
        });
    }
}
