<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use App\Models\AppointmentLog;
use App\Models\Staff;
use App\Models\User;
use App\Services\GoogleCalendar\GoogleCalendarEventPayloadBuilder;
use App\Services\GoogleCalendar\GoogleCalendarOutboxService;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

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
            $lockedAppointment->update([
                'status' => 'Completed',
                'completed_at' => now(),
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
                Log::error("Failed to send appointment feedback email for appointment {$lockedAppointment->id}: {$e->getMessage()}");
            }
        });
    }

    public function dispose(Appointment $appointment, Staff $targetStaff, ?string $remarks, User $actor): void
    {
        if ($appointment->status !== 'Pending') {
            throw new \InvalidArgumentException('Hanya janji temu yang menunggu verifikasi dapat didisposisikan.');
        }

        $actorStaff = $actor->staff;
        if ($actorStaff === null || $actorStaff->id !== $appointment->staff_id) {
            throw new \InvalidArgumentException('Anda tidak berhak mendisposisikan janji temu ini.');
        }

        $disposedAppointment = DB::transaction(function () use ($appointment, $targetStaff, $remarks, $actor, $actorStaff) {
            $lockedAppointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);

            if ($lockedAppointment->team_id !== null || $lockedAppointment->assigned_at !== null || $lockedAppointment->assigned_by !== null) {
                throw ValidationException::withMessages(['staff_id' => 'Gunakan penugasan untuk mengubah pegawai penanggung jawab.']);
            }

            if ($lockedAppointment->status !== 'Pending' || $lockedAppointment->staff_id !== $actorStaff->id) {
                throw new \InvalidArgumentException('Janji temu tidak lagi dapat didisposisikan.');
            }

            $actorCanHandleService = $actorStaff->is_active
                && $actorStaff->services()->whereKey($lockedAppointment->service_id)->exists();
            $targetCanHandleService = $targetStaff->is_active
                && ! $targetStaff->trashed()
                && $targetStaff->id !== $actorStaff->id
                && $targetStaff->services()->whereKey($lockedAppointment->service_id)->exists();

            if (! $actorCanHandleService) {
                throw new \InvalidArgumentException('Anda tidak terdaftar menangani layanan janji temu ini.');
            }

            if (! $targetCanHandleService) {
                throw new \InvalidArgumentException('Pegawai tujuan tidak menangani layanan janji temu ini.');
            }

            $lockedAppointment->update([
                'original_staff_id' => $lockedAppointment->original_staff_id ?? $actorStaff->id,
                'staff_id' => $targetStaff->id,
                'staff_reminder_sent_at' => null,
            ]);

            AppointmentLog::create([
                'appointment_id' => $lockedAppointment->id,
                'previous_status' => $lockedAppointment->status,
                'new_status' => $lockedAppointment->status,
                'previous_staff_id' => $actorStaff->id,
                'new_staff_id' => $targetStaff->id,
                'remarks' => $remarks,
                'actor_type' => $actor::class,
                'actor_id' => $actor->id,
            ]);

            return $lockedAppointment;
        });

        $this->notificationService->notifyStaff(
            $targetStaff,
            NotificationService::TYPE_APPOINTMENT_DISPOSED,
            'Janji Temu Didisposisikan kepada Anda',
            'Anda menjadi penanggung jawab baru untuk janji temu ini.',
            route('appointments.show', $disposedAppointment),
            'Lihat Detail Janji Temu',
        );
    }

    /**
     * Approve a pending appointment.
     */
    public function approve(Appointment $appointment, ?string $remarks = null, mixed $actor = null): void
    {
        DB::transaction(function () use ($appointment, $remarks, $actor) {
            $appointment = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $this->guardTransition($appointment, 'Approved');
            $this->assignments->guardCompleteAssignment($appointment);
            $this->guardAssignmentLetter($appointment);
            $previous = $appointment->status;
            $appointment->load(['service:id,workflow_type,default_duration_minutes', 'visitor.user:id,email']);
            $eligible = $appointment->isCalendarEligible();
            $duration = $eligible ? $appointment->service?->default_duration_minutes : null;
            $resolvedEmail = $eligible ? $appointment->visitor?->contact_email : null;
            $attendeeEmail = filter_var($resolvedEmail, FILTER_VALIDATE_EMAIL) !== false ? $resolvedEmail : null;
            $scheduledAt = Carbon::parse($appointment->getRawOriginal('scheduled_at'), 'UTC');

            $appointment->update([
                'status' => 'Approved',
                'calendar_duration_minutes' => $duration,
                'calendar_ends_at' => $duration !== null ? $scheduledAt->copy()->addMinutes($duration) : null,
                'calendar_location' => $eligible ? GoogleCalendarEventPayloadBuilder::DEFAULT_LOCATION : null,
                'calendar_attendee_email' => $attendeeEmail,
                'calendar_snapshotted_at' => $eligible ? now() : null,
            ]);
            if (empty($appointment->ticket_number)) {
                $this->visitQueueService->issueTicketForAppointment($appointment);
            }

            $this->calendarOutboxService->queueUpsert($appointment->fresh(['service', 'visitor.user']));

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

            $this->log($appointment, 'Rescheduled', 'Pending',
                $remarks ? "Dijadwal ulang dari {$previousScheduled}. {$remarks}" : "Dijadwal ulang dari {$previousScheduled}.",
                $actor,
            );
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
