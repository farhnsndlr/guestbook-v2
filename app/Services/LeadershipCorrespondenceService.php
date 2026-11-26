<?php

namespace App\Services;

use App\Enums\LeadershipCorrespondenceStatus;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Enums\VisitSource;
use App\Mail\LeadershipCorrespondenceStatusMail;
use App\Models\Appointment;
use App\Models\LeadershipCorrespondence;
use App\Models\User;
use App\Models\Visit;
use App\Services\GoogleCalendar\GoogleCalendarEventPayloadBuilder;
use App\Services\GoogleCalendar\GoogleCalendarOutboxService;
use Illuminate\Notifications\Notification as LaravelNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class LeadershipCorrespondenceService
{
    public function createFor(Visit|Appointment $subject): ?LeadershipCorrespondence
    {
        if (! $subject->service()->where(function ($query) {
            $query->where('workflow_type', ServiceWorkflowType::LeadershipCorrespondence->value)
                ->orWhere('code', 'KORESPONDENSI-PIMPINAN')
                ->orWhere('code', 'leadership-correspondence');
        })->exists()) {
            return null;
        }

        $column = $subject instanceof Visit ? 'visit_id' : 'appointment_id';
        $correspondence = LeadershipCorrespondence::firstOrCreate([$column => $subject->id], [
            'status' => LeadershipCorrespondenceStatus::Submitted,
            'submitted_at' => now(),
        ]);

        if ($correspondence->wasRecentlyCreated) {
            $correspondence->logs()->create(['event' => 'submitted', 'to_status' => LeadershipCorrespondenceStatus::Submitted->value]);
            DB::afterCommit(fn () => $this->notifySecretaries($correspondence, 'leadership.submitted', 'Korespondensi pimpinan baru'));
        }

        return $correspondence;
    }

    public function verify(LeadershipCorrespondence $correspondence, User $actor, ?string $directorEmail = null): LeadershipCorrespondence
    {
        [$from, $to] = match ($correspondence->status) {
            LeadershipCorrespondenceStatus::Submitted => [LeadershipCorrespondenceStatus::Submitted, LeadershipCorrespondenceStatus::UnderSecretaryReview],
            LeadershipCorrespondenceStatus::UnderSecretaryReview => [LeadershipCorrespondenceStatus::UnderSecretaryReview, LeadershipCorrespondenceStatus::Verified],
            LeadershipCorrespondenceStatus::NeedsRevision => [LeadershipCorrespondenceStatus::NeedsRevision, LeadershipCorrespondenceStatus::UnderReview],
            LeadershipCorrespondenceStatus::UnderReview => [LeadershipCorrespondenceStatus::UnderReview, LeadershipCorrespondenceStatus::Verified],
            default => throw ValidationException::withMessages(['status' => 'Invalid leadership correspondence transition.']),
        };

        $data = [];
        if ($directorEmail !== null) {
            $data['director_email'] = $directorEmail;
        }

        return $this->transition($correspondence, $actor, 'verify', [$from], $to, 'verified', $data);
    }

    public function approve(LeadershipCorrespondence $correspondence, User $actor, ?string $directorEmail = null): LeadershipCorrespondence
    {
        $data = [];
        if ($directorEmail !== null) {
            $data['director_email'] = $directorEmail;
        }

        return $this->transition($correspondence, $actor, 'approve', [LeadershipCorrespondenceStatus::Verified], LeadershipCorrespondenceStatus::Approved, 'approved', $data);
    }

    public function reject(LeadershipCorrespondence $correspondence, User $actor, string $reason): LeadershipCorrespondence
    {
        return $this->transition($correspondence, $actor, 'reject', [LeadershipCorrespondenceStatus::UnderSecretaryReview, LeadershipCorrespondenceStatus::UnderReview], LeadershipCorrespondenceStatus::Rejected, 'rejected', ['reason' => $reason]);
    }

    public function requestRevision(LeadershipCorrespondence $correspondence, User $actor, string $reason, ?string $publicNotes = null): LeadershipCorrespondence
    {
        return $this->transition($correspondence, $actor, 'requestRevision', [LeadershipCorrespondenceStatus::UnderSecretaryReview, LeadershipCorrespondenceStatus::UnderReview], LeadershipCorrespondenceStatus::NeedsRevision, 'revision_requested', ['reason' => $reason, 'public_notes' => $publicNotes], true);
    }

    public function forwardToLeadership(LeadershipCorrespondence $correspondence, User $actor, ?string $directorEmail = null): LeadershipCorrespondence
    {
        $data = [];
        if ($directorEmail !== null) {
            $data['director_email'] = $directorEmail;
        }

        return $this->transition($correspondence, $actor, 'forwardToLeadership', [LeadershipCorrespondenceStatus::Approved], LeadershipCorrespondenceStatus::ForwardedToLeadership, 'forwarded', $data);
    }

    public function recordResponse(LeadershipCorrespondence $correspondence, User $actor, ?string $publicResponse, ?string $internalResponse): LeadershipCorrespondence
    {
        return $this->transition($correspondence, $actor, 'recordResponse', [LeadershipCorrespondenceStatus::ForwardedToLeadership], LeadershipCorrespondenceStatus::Responded, 'response_recorded', [
            'public_response' => $publicResponse,
            'internal_response' => $internalResponse,
        ]);
    }

    public function complete(LeadershipCorrespondence $correspondence, User $actor): LeadershipCorrespondence
    {
        return $this->transition($correspondence, $actor, 'complete', [LeadershipCorrespondenceStatus::Responded], LeadershipCorrespondenceStatus::Completed, 'completed');
    }

    public function updateDirectorEmail(LeadershipCorrespondence $correspondence, User $actor, ?string $directorEmail): LeadershipCorrespondence
    {
        Gate::forUser($actor)->authorize('updateDirectorEmail', $correspondence);

        $normalized = filled($directorEmail) ? trim(strtolower($directorEmail)) : null;
        if ($normalized !== null && filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['director_email' => 'Format email Direktur tidak valid.']);
        }

        return DB::transaction(function () use ($correspondence, $actor, $normalized): LeadershipCorrespondence {
            $locked = LeadershipCorrespondence::query()->lockForUpdate()->findOrFail($correspondence->id);

            if ($locked->director_email === $normalized) {
                return $locked;
            }

            $locked->update(['director_email' => $normalized]);
            $locked->logs()->create([
                'event' => 'director_email_updated',
                'from_status' => $locked->status->value,
                'to_status' => $locked->status->value,
                'actor_id' => $actor->id,
                'reason' => $normalized ? "Email Direktur diatur ke {$normalized}" : 'Email Direktur dihapus',
            ]);

            $this->syncCalendarForCorrespondence($locked);

            return $locked->fresh();
        });
    }

    public function syncCalendarForCorrespondence(LeadershipCorrespondence $correspondence): void
    {
        $appointment = $correspondence->relationLoaded('appointment')
            ? $correspondence->appointment
            : $correspondence->appointment()->with(['service', 'visitor.user'])->first();

        if (! $appointment) {
            return;
        }

        // Only sync if appointment is Approved
        if ($appointment->status !== 'Approved') {
            return;
        }

        $outboxService = app(GoogleCalendarOutboxService::class);

        if ($appointment->isCalendarEligible()) {
            if ($appointment->calendar_snapshotted_at === null) {
                $duration = $appointment->service?->default_duration_minutes ?? 60;
                $resolvedVisitorEmail = $appointment->visitor?->contact_email;
                $attendeeEmail = filter_var($resolvedVisitorEmail, FILTER_VALIDATE_EMAIL) !== false ? $resolvedVisitorEmail : null;
                $scheduledAt = Carbon::parse($appointment->getRawOriginal('scheduled_at'), 'UTC');

                $appointment->update([
                    'calendar_duration_minutes' => $duration,
                    'calendar_ends_at' => $scheduledAt->copy()->addMinutes($duration),
                    'calendar_location' => GoogleCalendarEventPayloadBuilder::DEFAULT_LOCATION,
                    'calendar_attendee_email' => $attendeeEmail,
                    'calendar_snapshotted_at' => now(),
                ]);
            }

            $outboxService->queueUpsert($appointment->fresh(['service', 'visitor.user', 'staff.user', 'leadershipCorrespondence']));
        } else {
            $outboxService->queueCancel($appointment);
        }
    }

    public function cancelFor(Appointment $appointment): void
    {
        $correspondence = $appointment->leadershipCorrespondence;
        if ($correspondence?->status === LeadershipCorrespondenceStatus::Submitted) {
            $this->transitionWithoutActor($correspondence, LeadershipCorrespondenceStatus::Cancelled, 'cancelled');
        }
    }

    /** @param list<LeadershipCorrespondenceStatus> $from
     * @param  array{reason?: string|null, public_notes?: string|null, public_response?: string|null, internal_response?: string|null}  $data
     */
    private function transition(LeadershipCorrespondence $correspondence, User $actor, string $ability, array $from, LeadershipCorrespondenceStatus $to, string $event, array $data = [], bool $notifySecretaries = false): LeadershipCorrespondence
    {
        Gate::forUser($actor)->authorize($ability, $correspondence);

        $updated = DB::transaction(function () use ($correspondence, $actor, $from, $to, $event, $data): LeadershipCorrespondence {
            $locked = LeadershipCorrespondence::query()->lockForUpdate()->findOrFail($correspondence->id);
            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages([
                    'status' => "Invalid leadership correspondence transition: {$locked->status->value} to {$to->value}.",
                ]);
            }

            $previous = $locked->status;
            $attributes = [
                'status' => $to,
                'decision_reason' => $data['reason'] ?? null,
                'public_notes' => $data['public_notes'] ?? $locked->public_notes,
                'public_response' => $data['public_response'] ?? $locked->public_response,
                'internal_response' => $data['internal_response'] ?? $locked->internal_response,
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ];

            if (array_key_exists('director_email', $data)) {
                $normalized = filled($data['director_email']) ? trim(strtolower((string) $data['director_email'])) : null;
                if ($normalized !== null && filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
                    throw ValidationException::withMessages(['director_email' => 'Format email Direktur tidak valid.']);
                }
                $attributes['director_email'] = $normalized;
            }

            $locked->update($attributes);
            $locked->logs()->create([
                'event' => $event,
                'from_status' => $previous->value,
                'to_status' => $to->value,
                'actor_id' => $actor->id,
                'reason' => $data['reason'] ?? null,
                'public_notes' => $data['public_notes'] ?? null,
                'public_response' => $data['public_response'] ?? null,
                'internal_response' => $data['internal_response'] ?? null,
            ]);

            $this->syncCalendarForCorrespondence($locked);

            return $locked->fresh();
        });

        DB::afterCommit(function () use ($notifySecretaries, $updated): void {
            if ($notifySecretaries) {
                $this->notifySecretaries($updated, 'leadership.revision', 'Korespondensi membutuhkan revisi');
            }

            $this->notifyOwner($updated);
        });

        return $updated;
    }

    private function transitionWithoutActor(LeadershipCorrespondence $correspondence, LeadershipCorrespondenceStatus $to, string $event): void
    {
        DB::transaction(function () use ($correspondence, $to, $event): void {
            $locked = LeadershipCorrespondence::query()->lockForUpdate()->findOrFail($correspondence->id);
            if ($locked->status !== LeadershipCorrespondenceStatus::Submitted) {
                return;
            }
            $previous = $locked->status;
            $locked->update(['status' => $to]);
            $locked->logs()->create(['event' => $event, 'from_status' => $previous->value, 'to_status' => $to->value]);
        });
    }

    private function notifySecretaries(LeadershipCorrespondence $correspondence, string $type, string $title): void
    {
        try {
            Notification::send(User::permission('leadership-correspondence.view')->role(RoleName::LEADERSHIP_SECRETARY->value)->get(), $this->notification($type, $title, route('leadership-correspondences.show', $correspondence)));
        } catch (\Throwable $exception) {
            Log::warning('leadership correspondence notification failed', [
                'id' => $correspondence->id,
                'exception' => $exception::class,
            ]);
        }
    }

    private function notifyOwner(LeadershipCorrespondence $correspondence): void
    {
        $correspondence->loadMissing(['visit', 'appointment']);
        $subject = $correspondence->subject();

        if ($subject instanceof Visit && $subject->visit_source === VisitSource::WALK_IN->value) {
            return;
        }

        $title = 'Status korespondensi pimpinan diperbarui';
        $url = route('history.index');
        $visitor = $subject->visitor()->with('user')->first();

        try {
            $visitor?->user?->notify($this->notification('leadership.updated', $title, $url));

            if ($visitor?->contact_email) {
                Mail::to($visitor->contact_email)->send(new LeadershipCorrespondenceStatusMail(
                    $title,
                    'Status permohonan Anda: '.$correspondence->status->value.'.'.($correspondence->public_notes ? "\nCatatan: {$correspondence->public_notes}" : ''),
                    $url,
                ));
            }
        } catch (\Throwable $exception) {
            Log::warning('leadership correspondence owner notification failed', [
                'id' => $correspondence->id,
                'exception' => $exception::class,
            ]);
        }
    }

    private function notification(string $type, string $title, string $url): LaravelNotification
    {
        return new class($type, $title, $url) extends LaravelNotification
        {
            public function __construct(private string $type, private string $title, private string $url) {}

            public function via(object $notifiable): array
            {
                return ['database'];
            }

            public function databaseType(object $notifiable): string
            {
                return $this->type;
            }

            public function toArray(object $notifiable): array
            {
                return ['title' => $this->title, 'message' => $this->title, 'url' => $this->url];
            }
        };
    }
}
