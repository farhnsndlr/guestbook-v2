<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Enums\ServiceWorkflowType;
use App\Services\GoogleCalendar\GoogleCalendarEventPayloadBuilder;
use App\Services\LeadershipCorrespondenceService;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property string $visitor_id
 * @property string $staff_id
 * @property string|null $original_staff_id
 * @property string $service_id
 * @property Carbon $scheduled_at
 * @property int|null $calendar_duration_minutes
 * @property Carbon|null $calendar_ends_at
 * @property string|null $calendar_location
 * @property string|null $calendar_attendee_email
 * @property Carbon|null $calendar_snapshotted_at
 * @property Carbon|null $original_scheduled_at
 * @property string|null $purpose
 * @property string|null $description
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property string|null $meeting_result
 * @property string|null $follow_up
 * @property string|null $follow_up_status
 * @property Carbon|null $result_recorded_at
 * @property int|null $result_recorded_by
 * @property string $status
 * @property string|null $rejection_reason
 * @property Carbon|null $rescheduled_to
 * @property Carbon|null $visitor_reminder_sent_at
 * @property Carbon|null $staff_reminder_sent_at
 * @property Carbon|null $feedback_email_sent_at
 * @property string|null $feedback_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Visitor $visitor
 * @property-read Staff $staff
 * @property-read Staff|null $originalStaff
 * @property-read Service $service
 * @property-read Collection<int, AppointmentLog> $logs
 * @property-read AssignmentLetter|null $assignmentLetter
 * @property-read Feedback|null $feedback
 */
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'appointments';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $hidden = [
        'calendar_attendee_email',
    ];

    protected $fillable = [
        'visitor_id',
        'staff_id',
        'original_staff_id',
        'service_id',
        'team_id',
        'assigned_by',
        'assigned_at',
        'ticket_lifecycle_version',
        'ticket_issuance_id',
        'issued_team_id',
        'ticket_issued_at',
        'queue_date',
        'queue_number',
        'scheduled_at',
        'calendar_duration_minutes',
        'calendar_ends_at',
        'calendar_location',
        'calendar_attendee_email',
        'calendar_snapshotted_at',
        'original_scheduled_at',
        'started_at',
        'completed_at',
        'purpose',
        'description',
        'status',
        'ticket_number',
        'rejection_reason',
        'rescheduled_to',
        'visitor_reminder_sent_at',
        'staff_reminder_sent_at',
        'feedback_email_sent_at',
        'feedback_token',
        'meeting_result',
        'follow_up',
        'follow_up_status',
        'result_recorded_at',
        'result_recorded_by',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'calendar_duration_minutes' => 'integer',
            'calendar_ends_at' => 'datetime',
            'calendar_snapshotted_at' => 'datetime',
            'original_scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'rescheduled_to' => 'datetime',
            'visitor_reminder_sent_at' => 'datetime',
            'staff_reminder_sent_at' => 'datetime',
            'feedback_email_sent_at' => 'datetime',
            'result_recorded_at' => 'datetime',
            'assigned_at' => 'datetime',
            'queue_date' => 'date',
            'ticket_issued_at' => 'datetime',
        ];
    }

    public function resolveDirectorEmail(): ?string
    {
        $correspondence = $this->relationLoaded('leadershipCorrespondence')
            ? $this->leadershipCorrespondence
            : $this->leadershipCorrespondence()->first();

        $email = $correspondence?->director_email;

        if (blank($email)) {
            return null;
        }

        $filtered = filter_var(trim(strtolower((string) $email)), FILTER_VALIDATE_EMAIL);

        return $filtered !== false ? (string) $filtered : null;
    }

    public function isLeadershipCorrespondenceService(): bool
    {
        $workflowType = $this->relationLoaded('service')
            ? $this->service?->workflow_type
            : $this->service()->value('workflow_type');

        $type = ServiceWorkflowType::tryFrom($workflowType instanceof ServiceWorkflowType ? $workflowType->value : (string) $workflowType);

        return $type === ServiceWorkflowType::LeadershipCorrespondence;
    }

    public function isCalendarEligible(): bool
    {
        return true;
    }

    public function isCalendarReady(): bool
    {
        $hasRequiredAttendeeSnapshot = $this->isLeadershipCorrespondenceService()
            || filled($this->calendar_attendee_email);

        return $this->isCalendarEligible()
            && $this->calendar_snapshotted_at !== null
            && $this->calendar_duration_minutes !== null
            && $this->calendar_ends_at !== null
            && filled($this->calendar_location)
            && $hasRequiredAttendeeSnapshot;
    }

    /**
     * Populate immutable calendar snapshot fields when not yet recorded.
     */
    public function ensureCalendarSnapshot(): bool
    {
        if ($this->calendar_snapshotted_at !== null || ! $this->isCalendarEligible()) {
            return false;
        }

        $this->loadMissing(['service', 'visitor.user']);
        $isLeadership = $this->isLeadershipCorrespondenceService();
        $duration = $this->service?->default_duration_minutes ?? ($isLeadership ? 60 : null);
        $resolvedEmail = $this->visitor?->contact_email;
        $attendeeEmail = filter_var($resolvedEmail, FILTER_VALIDATE_EMAIL) !== false ? $resolvedEmail : null;
        $rawScheduledAt = $this->getRawOriginal('scheduled_at') ?? $this->scheduled_at;
        $scheduledAt = Carbon::parse($rawScheduledAt, 'UTC');

        $this->update([
            'calendar_duration_minutes' => $duration,
            'calendar_ends_at' => $duration !== null ? $scheduledAt->copy()->addMinutes($duration) : null,
            'calendar_location' => GoogleCalendarEventPayloadBuilder::DEFAULT_LOCATION,
            'calendar_attendee_email' => $attendeeEmail,
            'calendar_snapshotted_at' => now(),
        ]);

        return true;
    }

    /**
     * Keep Leadership Correspondence visitor attendee snapshot up to date before calendar sync.
     */
    public function refreshLeadershipAttendeeSnapshot(): void
    {
        if (! $this->isLeadershipCorrespondenceService()) {
            return;
        }

        $this->loadMissing(['visitor.user:id,email']);
        $resolvedEmail = $this->visitor?->contact_email;
        $attendeeEmail = filter_var($resolvedEmail, FILTER_VALIDATE_EMAIL) !== false ? $resolvedEmail : null;

        if ($attendeeEmail !== null && $this->getRawOriginal('calendar_attendee_email') !== $attendeeEmail) {
            $this->update(['calendar_attendee_email' => $attendeeEmail]);
        }
    }

    /** @return array{ready: bool, summary: string, missing_reasons: list<string>, starts_at: string|null, ends_at: string|null, duration_minutes: int|null, location: string|null} */
    public function calendarSummary(): array
    {
        $eligible = $this->isCalendarEligible();
        $missingReasons = [];

        if (! $eligible) {
            $missingReasons[] = 'Kelayakan kalender belum terselesaikan.';
        } else {
            if ($this->calendar_duration_minutes === null || $this->calendar_ends_at === null) {
                $missingReasons[] = 'Durasi rencana janji temu belum tersedia.';
            }

            if (blank($this->calendar_location)) {
                $missingReasons[] = 'Lokasi kalender belum tersedia.';
            }

            if (! $this->isLeadershipCorrespondenceService() && blank($this->calendar_attendee_email)) {
                $missingReasons[] = 'Email peserta belum tersedia atau tidak valid.';
            }
        }

        return [
            'ready' => $this->isCalendarReady(),
            'summary' => $this->isCalendarReady() ? 'Data Calendar siap' : 'Data Calendar belum siap',
            'missing_reasons' => $missingReasons,
            'starts_at' => $this->scheduled_at?->toISOString(),
            'ends_at' => $this->calendar_ends_at?->toISOString(),
            'duration_minutes' => $this->calendar_duration_minutes,
            'location' => $this->calendar_location,
        ];
    }

    public function hasChangedSchedule(): bool
    {
        if (! $this->scheduled_at || ! $this->original_scheduled_at) {
            return false;
        }

        return ! $this->original_scheduled_at->equalTo($this->scheduled_at);
    }

    /**
     * Ensure a feedback token exists on the appointment.
     */
    public function ensureFeedbackToken(): string
    {
        if (empty($this->feedback_token)) {
            $this->feedback_token = Str::random(32);
            $this->saveQuietly();
        }

        return $this->feedback_token;
    }

    /**
     * Get the visitor for this appointment.
     */
    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class, 'visitor_id', 'id');
    }

    /**
     * Get the staff member for this appointment.
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id', 'id')->withTrashed();
    }

    public function originalStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'original_staff_id', 'id')->withTrashed();
    }

    /**
     * Get the service for this appointment.
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_id', 'id');
    }

    public function visit(): HasOne
    {
        return $this->hasOne(Visit::class, 'appointment_id');
    }

    public function ticketNumber(): ?string
    {
        if (! empty($this->ticket_number)) {
            return $this->ticket_number;
        }

        if ($this->relationLoaded('visit') && $this->visit !== null) {
            return $this->visit->queueLabel();
        }

        return null;
    }

    public function resultRecorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'result_recorded_by');
    }

    public function leadershipCorrespondence(): HasOne
    {
        return $this->hasOne(LeadershipCorrespondence::class);
    }

    /**
     * Get the feedback for this appointment.
     */
    public function feedback(): HasOne
    {
        return $this->hasOne(Feedback::class, 'appointment_id', 'id');
    }

    /**
     * Get the logs for this appointment.
     *
     * @return HasMany<AppointmentLog>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(AppointmentLog::class, 'appointment_id', 'id')->orderBy('created_at');
    }

    public function googleCalendarMapping(): HasOne
    {
        return $this->hasOne(AppointmentGoogleCalendarMapping::class);
    }

    public function googleCalendarOutboxItems(): HasMany
    {
        return $this->hasMany(GoogleCalendarOutboxItem::class);
    }

    /**
     * Get the assignment letter attached to this appointment.
     *
     * @return MorphOne<AssignmentLetter>
     */
    public function assignmentLetter(): MorphOne
    {
        return $this->morphOne(AssignmentLetter::class, 'assignable');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class)->withTrashed();
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    protected static function booted(): void
    {
        static::created(fn (Appointment $appointment) => app(LeadershipCorrespondenceService::class)->createFor($appointment));
        static::updating(function (self $appointment): void {
            if ($appointment->getRawOriginal('ticket_issuance_id') !== null
                && $appointment->isDirty(['ticket_number', 'ticket_issuance_id', 'issued_team_id', 'ticket_issued_at', 'queue_date', 'queue_number', 'service_id'])) {
                throw new \LogicException('Issued ticket snapshot is immutable.');
            }
        });
    }

    public function assignmentHistories(): MorphMany
    {
        return $this->morphMany(AssignmentHistory::class, 'assignable')->latest();
    }

    public function scopeAssignedTo(Builder $query, Staff|string $staff): Builder
    {
        return $query->where('staff_id', $staff instanceof Staff ? $staff->id : $staff);
    }

    /**
     * Scope a query to filter by status.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopeStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    /**
     * Scope a query to only include pending appointments.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'Pending');
    }

    /**
     * Scope a query to search appointments by visitor name or purpose.
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($search) {
            $q->where('purpose', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('meeting_result', 'like', "%{$search}%")
                ->orWhere('follow_up', 'like', "%{$search}%")
                ->orWhereHas('visitor', function (Builder $visitorQuery) use ($search) {
                    $visitorQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('institution_name', 'like', "%{$search}%");
                })
                ->orWhereHas('service', fn (Builder $serviceQuery) => $serviceQuery->where('name', 'like', "%{$search}%"))
                ->orWhereHas('staff', fn (Builder $staffQuery) => $staffQuery->where('name', 'like', "%{$search}%"));
        });
    }

    /**
     * Scope a query to include active appointments needing reminders for a specific target date (default tomorrow H-1).
     *
     * @param  Builder<Appointment>  $query
     * @return Builder<Appointment>
     */
    public function scopeNeedsReminder(Builder $query, ?Carbon $date = null): Builder
    {
        $targetDate = ($date ?? Carbon::today(config('app.timezone') ?: 'Asia/Jakarta')->addDay())->toDateString();

        return $query
            ->whereIn('status', [AppointmentStatus::PENDING->value, AppointmentStatus::APPROVED->value])
            ->whereDate('scheduled_at', $targetDate)
            ->where(function (Builder $q) {
                $q->whereNull('visitor_reminder_sent_at')
                    ->orWhereNull('staff_reminder_sent_at');
            });
    }
}
