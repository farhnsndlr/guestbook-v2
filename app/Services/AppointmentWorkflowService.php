<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\RoleName;
use App\Enums\VisitStatus;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use App\Models\AppointmentGoogleCalendarMapping;
use App\Models\AppointmentLog;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Services\GoogleCalendar\GoogleCalendarOutboxService;
use DateTimeInterface;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class AppointmentWorkflowService
{
    public function __construct(
        private VisitQueueService $visitQueueService,
        private NotificationService $notificationService,
        private MeetingAssignmentService $assignments,
        private ?ServiceBreakService $breakService = null,
        private ?GoogleCalendarOutboxService $calendarOutboxService = null,
    ) {
        $this->breakService ??= app(ServiceBreakService::class);
        $this->calendarOutboxService ??= app(GoogleCalendarOutboxService::class);
    }

    /**
     * Valid transitions from each status.
     *
     * @var array<string, array<string>>
     */
    protected array $validTransitions = [
        'Pending' => ['Approved', 'Rejected', 'Rescheduled', 'Cancelled'],
        'Rescheduled' => ['Pending'], // rescheduling sets back to Pending then re-approves
        'Approved' => ['In Progress', 'Cancelled', 'No Show'],
        'In Progress' => ['Completed', 'Cancelled'],
        'Completed' => [], // terminal
        'Rejected' => [], // terminal
        'Cancelled' => [], // terminal
        'No Show' => [], // terminal
    ];

    /**
     * Start the appointment meeting (In Progress).
     */
    public function start(Appointment $appointment, ?string $remarks = null, mixed $actor = null): void
    {
        DB::transaction(function () use ($appointment, $remarks, $actor) {
            $lockedAppointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $this->guardTransition($lockedAppointment, 'In Progress');
            $this->assignments->guardCompleteAssignment($lockedAppointment);

            if ($lockedAppointment->started_at !== null) {
                throw new \InvalidArgumentException('Pertemuan sudah pernah dimulai.');
            }

            $previous = $lockedAppointment->status;
            $startedAt = now();
            $lockedAppointment->update([
                'status' => 'In Progress',
                'started_at' => $startedAt,
            ]);

            $this->visitQueueService->createForAppointment($lockedAppointment);
            $this->log($lockedAppointment, $previous, 'In Progress', $remarks, $actor, $startedAt);
        });
    }

    /**
     * Complete the appointment meeting and immediately send feedback email.
     */
    public function complete(Appointment $appointment, ?string $remarks = null, mixed $actor = null): void
    {
        DB::transaction(function () use ($appointment, $remarks, $actor) {
            $lockedAppointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $this->guardTransition($lockedAppointment, 'Completed');

            $this->assignments->guardCompleteAssignment($lockedAppointment);

            $previous = $lockedAppointment->status;
            $completedAt = now();
            $lockedAppointment->update([
                'status' => 'Completed',
                'completed_at' => $completedAt,
            ]);
            Visit::query()
                ->where('appointment_id', $lockedAppointment->id)
                ->where('visit_status', '!=', VisitStatus::COMPLETED->value)
                ->update([
                    'visit_status' => VisitStatus::COMPLETED->value,
                    'completed_at' => $completedAt,
                ]);
            $lockedAppointment->ensureFeedbackToken();

            $this->log($lockedAppointment, $previous, 'Completed', $remarks, $actor);
        });

        // Immediately send feedback email to visitor
        $this->sendFeedbackEmail($appointment);
    }

    /**
     * Send instant feedback email to the visitor after the appointment is completed.
     * Guaranteed to send at most once using feedback_email_sent_at and database locking.
     */
    public function sendFeedbackEmail(Appointment $appointment): void
    {
        DB::transaction(function () use ($appointment) {
            /** @var Appointment|null $lockedAppointment */
            $lockedAppointment = Appointment::where('id', $appointment->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedAppointment) {
                return;
            }

            if ($lockedAppointment->feedback_email_sent_at !== null) {
                return;
            }

            if ($lockedAppointment->status !== AppointmentStatus::COMPLETED->value) {
                return;
            }

            $visitor = $lockedAppointment->visitor;
            $visitorEmail = $visitor?->user?->email ?? $visitor?->email;

            if (empty($visitorEmail)) {
                $lockedAppointment->update(['feedback_email_sent_at' => now()]);

                return;
            }

            $token = $lockedAppointment->ensureFeedbackToken();
            $visitorName = $visitor?->name ?? 'Pengunjung';
            $serviceName = $lockedAppointment->service?->name ?? '-';
            $completedAt = $lockedAppointment->completed_at ?? now();
            $completedAtFormatted = $completedAt->setTimezone(config('app.timezone') ?: 'Asia/Jakarta')->translatedFormat('l, d F Y · H:i').' WIB';

            $url = route('public.feedback.show', $token);

            $title = 'Bagaimana Pengalaman Anda di Portal Layanan Ditdaya?';
            $message = "Halo {$visitorName},\n\nPertemuan Anda untuk {$serviceName} telah selesai.\n\nTerima kasih telah menggunakan layanan Direktorat Sumber Daya.\n\nKami ingin mengetahui pengalaman Anda selama menggunakan layanan kami. Feedback Anda sangat berharga untuk membantu kami meningkatkan kualitas pelayanan.";

            $details = [
                'Pengunjung' => $visitorName,
                'Layanan' => $serviceName,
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

                $lockedAppointment->update(['feedback_email_sent_at' => now()]);
            } catch (\Throwable $e) {
                Log::warning('appointment feedback email failed', [
                    'appointment_id' => $lockedAppointment->id,
                    'exception' => $e::class,
                ]);
            }
        });
    }

    public function dispose(Appointment $appointment, Staff $targetStaff, ?string $remarks, User $actor): void
    {
        Response::deny('Gunakan jalur assignment resmi untuk mengubah PIC.')->authorize();
    }

    /**
     * Approve a pending appointment.
     */
    public function approve(
        Appointment $appointment,
        ?string $remarks = null,
        mixed $actor = null,
        ?string $directorEmail = null,
        bool $hasDirectorEmail = false,
    ): void {
        $normalizedDirectorEmail = null;
        if ($hasDirectorEmail) {
            $normalizedDirectorEmail = filled($directorEmail) ? trim(strtolower($directorEmail)) : null;
            if ($normalizedDirectorEmail !== null && filter_var($normalizedDirectorEmail, FILTER_VALIDATE_EMAIL) === false) {
                throw new \InvalidArgumentException('Format email Direktur tidak valid.');
            }
        }

        DB::transaction(function () use ($appointment, $remarks, $actor, $hasDirectorEmail, $normalizedDirectorEmail) {
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $this->guardTransition($appointment, 'Approved');
            $this->assignments->guardCompleteAssignment($appointment);
            $this->guardAssignmentLetter($appointment);
            $previous = $appointment->status;
            $appointment->load(['service:id,workflow_type,default_duration_minutes', 'visitor.user:id,email', 'leadershipCorrespondence']);

            if ($hasDirectorEmail && $appointment->isLeadershipCorrespondenceService() && $appointment->leadershipCorrespondence !== null) {
                $correspondence = $appointment->leadershipCorrespondence;
                if ($correspondence->director_email !== $normalizedDirectorEmail) {
                    $correspondence->update(['director_email' => $normalizedDirectorEmail]);
                    $correspondence->logs()->create([
                        'event' => 'director_email_updated',
                        'from_status' => $correspondence->status->value,
                        'to_status' => $correspondence->status->value,
                        'actor_id' => $actor instanceof User ? $actor->id : null,
                        'reason' => $normalizedDirectorEmail ? "Email Direktur diatur ke {$normalizedDirectorEmail}" : 'Email Direktur dikosongkan',
                    ]);
                }
            }

            $appointment->update([
                'status' => 'Approved',
            ]);

            $appointment->ensureCalendarSnapshot();

            if (empty($appointment->ticket_number) && $appointment->ticket_lifecycle_version !== null) {
                $this->visitQueueService->issueTicketForAppointment($appointment);
            }

            $this->calendarOutboxService->queueUpsert(
                $appointment->fresh(['service', 'visitor.user', 'staff.user', 'leadershipCorrespondence'])
            );

            $this->log($appointment, $previous, 'Approved', $remarks, $actor);
        });
    }

    /**
     * Reject an appointment with a required reason.
     */
    public function reject(Appointment $appointment, string $reason, mixed $actor = null): void
    {
        $this->guardTransition($appointment, 'Rejected');

        DB::transaction(function () use ($appointment, $reason, $actor) {
            $previous = $appointment->status;
            $appointment->update([
                'status' => 'Rejected',
                'rejection_reason' => $reason,
            ]);

            if ($appointment->isLeadershipCorrespondenceService()
                || AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->exists()) {
                $this->calendarOutboxService->queueCancel($appointment);
            }

            $this->log($appointment, $previous, 'Rejected', $reason, $actor);
        });
    }

    /**
     * Cancel an appointment.
     */
    public function cancel(Appointment $appointment, ?string $remarks = null, mixed $actor = null): void
    {
        $this->guardTransition($appointment, 'Cancelled');

        DB::transaction(function () use ($appointment, $remarks, $actor) {
            $previous = $appointment->status;
            $appointment->update(['status' => 'Cancelled']);

            $this->calendarOutboxService->queueCancel($appointment);

            $this->log($appointment, $previous, 'Cancelled', $remarks, $actor);

            $this->notifyAssignedSecretaryOperationalUpdate(
                $appointment,
                $actor,
                'Janji Temu Dibatalkan',
                'Janji temu Korespondensi Pimpinan telah dibatalkan.',
            );
        });
    }

    /**
     * Reschedule an appointment — sets status back to Pending with new schedule.
     */
    public function reschedule(Appointment $appointment, string $newScheduledAt, ?string $remarks = null, mixed $actor = null): void
    {
        $this->breakService->assertNotBreakTime($newScheduledAt);

        DB::transaction(function () use ($appointment, $newScheduledAt, $remarks, $actor) {
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $this->guardTransition($appointment, 'Rescheduled');
            $previous = $appointment->status;
            $previousScheduled = $appointment->scheduled_at;
            $jakartaScheduledAt = Carbon::parse($newScheduledAt, 'Asia/Jakarta');
            $scheduledAt = Carbon::createFromFormat('Y-m-d H:i:s', $jakartaScheduledAt->format('Y-m-d H:i:s'), 'UTC');

            $appointment->update([
                'status' => 'Rescheduled',
                'rescheduled_to' => $scheduledAt,
            ]);

            // Log the reschedule action
            $this->log($appointment, $previous, 'Rescheduled', $remarks, $actor);

            // Immediately move back to Pending with the new schedule
            $appointment->update([
                'status' => 'Pending',
                'original_scheduled_at' => $appointment->original_scheduled_at ?? $previousScheduled,
                'scheduled_at' => $scheduledAt,
                'calendar_ends_at' => $appointment->calendar_duration_minutes !== null
                    ? $scheduledAt->copy()->addMinutes($appointment->calendar_duration_minutes)
                    : null,
                'visitor_reminder_sent_at' => null,
                'staff_reminder_sent_at' => null,
            ]);

            if ($appointment->isLeadershipCorrespondenceService() && $this->assignments->hasCompleteAssignment($appointment)) {
                $appointment->ensureCalendarSnapshot();
                $this->calendarOutboxService->queueUpsert(
                    $appointment->fresh(['service', 'visitor.user', 'staff.user', 'leadershipCorrespondence'])
                );
            }

            $this->log($appointment, 'Rescheduled', 'Pending',
                $remarks ? "Dijadwal ulang dari {$previousScheduled}. {$remarks}" : "Dijadwal ulang dari {$previousScheduled}.",
                $actor,
            );

            $formattedNew = $jakartaScheduledAt->translatedFormat('l, d F Y, H:i').' WIB';
            $this->notifyAssignedSecretaryOperationalUpdate(
                $appointment,
                $actor,
                'Jadwal Janji Temu Diperbarui',
                "Jadwal janji temu Korespondensi Pimpinan diperbarui ke {$formattedNew}.",
            );
        });
    }

    private function notifyAssignedSecretaryOperationalUpdate(
        Appointment $appointment,
        mixed $actor,
        string $title,
        string $message,
    ): void {
        if (! $appointment->isLeadershipCorrespondenceService()) {
            return;
        }

        $appointment->loadMissing(['staff.user', 'visitor', 'service', 'leadershipCorrespondence']);
        $staff = $appointment->staff;
        $correspondence = $appointment->leadershipCorrespondence;

        if (! $staff || ! $correspondence) {
            return;
        }

        if ($actor instanceof User && $staff->user_id === $actor->id) {
            return;
        }

        $staffUser = $staff->user;
        $isSecretaryRecipient = $staffUser !== null
            && $staffUser->hasRole(RoleName::LEADERSHIP_SECRETARY->value)
            && ! $staffUser->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);

        if (! $isSecretaryRecipient) {
            return;
        }

        $details = [
            'Pengunjung' => $appointment->visitor?->name ?? 'Pengunjung',
            'Instansi' => $appointment->visitor?->institution_name ?: 'Umum / Mandiri',
            'Layanan' => $appointment->service?->name ?? '-',
            'Jadwal Pertemuan' => $appointment->scheduled_at
                ? $appointment->scheduled_at->timezone('Asia/Jakarta')->translatedFormat('l, d F Y, H:i').' WIB'
                : '-',
        ];

        $url = route('leadership-correspondences.show', $correspondence);

        DB::afterCommit(function () use ($staff, $title, $message, $url, $details): void {
            try {
                $this->notificationService->notifyStaff(
                    $staff,
                    NotificationService::TYPE_APPOINTMENT_CREATED,
                    $title,
                    $message,
                    $url,
                    'Lihat Detail Janji Temu',
                    $details,
                );
            } catch (\Throwable $e) {
                Log::warning('secretary operational notification failed', [
                    'staff_id' => $staff->id,
                    'exception' => $e::class,
                ]);
            }
        });
    }

    /**
     * Mark an approved appointment as No Show.
     */
    public function markNoShow(Appointment $appointment, ?string $remarks = null, mixed $actor = null): void
    {
        $this->guardTransition($appointment, 'No Show');

        DB::transaction(function () use ($appointment, $remarks, $actor) {
            $previous = $appointment->status;
            $appointment->update(['status' => 'No Show']);

            $this->log($appointment, $previous, 'No Show', $remarks, $actor);
        });
    }

    /**
     * Validate that a transition is allowed.
     *
     * @throws \InvalidArgumentException
     */
    protected function guardTransition(Appointment $appointment, string $newStatus): void
    {
        $allowed = $this->validTransitions[$appointment->status] ?? [];

        if (! in_array($newStatus, $allowed, true)) {
            throw new \InvalidArgumentException(
                "Transisi dari '{$appointment->status}' ke '{$newStatus}' tidak diizinkan."
            );
        }
    }

    /**
     * Guard that assignment letter relation and physical file exist and are valid.
     */
    protected function guardAssignmentLetter(Appointment $appointment): void
    {
        $letter = $appointment->assignmentLetter()->whereNull('deleted_at')->first();

        if (! $letter) {
            throw new \InvalidArgumentException('Surat tugas belum tersedia.');
        }

        if ($letter->assignable_type !== $appointment->getMorphClass() || $letter->assignable_id !== $appointment->id) {
            throw new \InvalidArgumentException('Surat tugas tidak terhubung dengan record yang benar.');
        }

        if (blank($letter->file_path)) {
            throw new \InvalidArgumentException('Berkas surat tugas tidak ditemukan atau tidak dapat diverifikasi.');
        }

        if (! Storage::disk('assignment-letters')->exists($letter->file_path)) {
            throw new \InvalidArgumentException('Berkas surat tugas tidak ditemukan atau tidak dapat diverifikasi.');
        }
    }

    /**
     * Create an immutable audit log entry.
     */
    protected function log(Appointment $appointment, string $previousStatus, string $newStatus, ?string $remarks, mixed $actor, ?DateTimeInterface $startedAt = null): void
    {
        AppointmentLog::create([
            'appointment_id' => $appointment->id,
            'previous_status' => $previousStatus,
            'new_status' => $newStatus,
            'scheduled_at' => $startedAt ? $appointment->scheduled_at : null,
            'started_at' => $startedAt,
            'remarks' => $remarks,
            'actor_type' => $actor ? get_class($actor) : null,
            'actor_id' => $actor ? $actor->id : null,
        ]);
    }
}
