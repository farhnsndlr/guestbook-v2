<?php

namespace App\Services;

use App\Jobs\SendAppointmentFeedbackReminderJob;
use App\Models\Appointment;
use App\Models\AppointmentLog;
use Illuminate\Support\Facades\DB;

class AppointmentWorkflowService
{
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
        $this->guardTransition($appointment, 'In Progress');

        DB::transaction(function () use ($appointment, $remarks, $actor) {
            $previous = $appointment->status;
            $appointment->update([
                'status' => 'In Progress',
                'started_at' => now(),
            ]);

            $this->log($appointment, $previous, 'In Progress', $remarks, $actor);
        });
    }

    /**
     * Complete the appointment meeting.
     */
    public function complete(Appointment $appointment, ?string $remarks = null, mixed $actor = null): void
    {
        $this->guardTransition($appointment, 'Completed');

        DB::transaction(function () use ($appointment, $remarks, $actor) {
            $previous = $appointment->status;
            $appointment->update([
                'status' => 'Completed',
                'completed_at' => now(),
            ]);
            $appointment->ensureFeedbackToken();

            $this->log($appointment, $previous, 'Completed', $remarks, $actor);
        });

        // Dispatch delayed feedback reminder job (1 hour delay)
        SendAppointmentFeedbackReminderJob::dispatch($appointment)->delay(now()->addHour());
    }

    /**
     * Approve a pending appointment.
     */
    public function approve(Appointment $appointment, ?string $remarks = null, mixed $actor = null): void
    {
        $this->guardTransition($appointment, 'Approved');

        DB::transaction(function () use ($appointment, $remarks, $actor) {
            $previous = $appointment->status;
            $appointment->update(['status' => 'Approved']);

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

            $this->log($appointment, $previous, 'Cancelled', $remarks, $actor);
        });
    }

    /**
     * Reschedule an appointment — sets status back to Pending with new schedule.
     */
    public function reschedule(Appointment $appointment, string $newScheduledAt, ?string $remarks = null, mixed $actor = null): void
    {
        $this->guardTransition($appointment, 'Rescheduled');

        DB::transaction(function () use ($appointment, $newScheduledAt, $remarks, $actor) {
            $previous = $appointment->status;
            $previousScheduled = $appointment->scheduled_at;

            $appointment->update([
                'status' => 'Rescheduled',
                'rescheduled_to' => $newScheduledAt,
            ]);

            // Log the reschedule action
            $this->log($appointment, $previous, 'Rescheduled', $remarks, $actor);

            // Immediately move back to Pending with the new schedule
            $appointment->update([
                'status' => 'Pending',
                'scheduled_at' => $newScheduledAt,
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
     * Create an immutable audit log entry.
     */
    protected function log(Appointment $appointment, string $previousStatus, string $newStatus, ?string $remarks, mixed $actor): void
    {
        AppointmentLog::create([
            'appointment_id' => $appointment->id,
            'previous_status' => $previousStatus,
            'new_status' => $newStatus,
            'remarks' => $remarks,
            'actor_type' => $actor ? get_class($actor) : null,
            'actor_id' => $actor ? $actor->id : null,
        ]);
    }
}
