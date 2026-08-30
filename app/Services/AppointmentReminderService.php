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

            $dateFormatted = $lockedAppointment->scheduled_at->translatedFormat('l, d F Y');
            $timeFormatted = $lockedAppointment->scheduled_at->format('H:i');
            $serviceName = $lockedAppointment->service?->name ?? '-';
            $staffName = $lockedAppointment->staff?->name ?? 'Petugas Layanan';
            $visitorName = $lockedAppointment->visitor?->name ?? 'Pengunjung';
            $visitorInstitution = $lockedAppointment->visitor?->institution_name ?: 'Umum / Mandiri';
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
                        "Ini adalah pengingat resmi bahwa Anda memiliki jadwal janji temu layanan di Direktorat Sumber Daya, Kemdiktisaintek yang akan dilaksanakan besok.\n\n".
                        'Mohon hadir 10–15 menit sebelum waktu yang ditentukan. Pastikan Anda membawa kartu identitas yang berlaku serta dokumen pendukung atau surat tugas (jika diperlukan).';

                    $details = [
                        'Layanan' => $serviceName,
                        'Pegawai yang Ditemui' => $staffName,
                        'Hari & Tanggal' => $dateFormatted,
                        'Waktu' => "{$timeFormatted} WIB",
                        'Lokasi' => 'Kantor Direktorat Sumber Daya, Gedung D Kemdiktisaintek, Senayan, Jakarta Pusat',
                    ];

                    $notice = 'Jika Anda berhalangan hadir atau memerlukan penyesuaian jadwal, silakan akses portal layanan sebelum jadwal pertemuan.';

                    try {
                        $mail = new NotificationMail(
                            title: $title,
                            message: $body,
                            url: $url,
                            buttonText: 'Lihat Detail Janji Temu',
                            details: $details,
                            notice: $notice,
                        );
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
                        "Ini adalah pengingat bahwa terdapat pengunjung yang memiliki jadwal janji temu layanan dengan Anda besok di Portal Layanan Ditdaya.\n\n".
                        'Mohon mempersiapkan waktu dan materi layanan sesuai dengan agenda pertemuan tersebut.';

                    $details = [
                        'Pengunjung' => $visitorName,
                        'Instansi' => $visitorInstitution,
                        'Layanan' => $serviceName,
                        'Hari & Tanggal' => $dateFormatted,
                        'Waktu' => "{$timeFormatted} WIB",
                    ];

                    try {
                        $mail = new NotificationMail(
                            title: $title,
                            message: $body,
                            url: $url,
                            buttonText: 'Buka Detail Janji Temu',
                            details: $details,
                        );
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
