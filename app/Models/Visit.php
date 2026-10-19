<?php

namespace App\Models;

use App\Services\LeadershipCorrespondenceService;
use Database\Factories\VisitFactory;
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
 * @property string|null $appointment_id
 * @property string $staff_id
 * @property string $service_id
 * @property string $visit_source
 * @property string $visit_status
 * @property Carbon|null $queue_date
 * @property string|null $queue_type
 * @property int|null $queue_number
 * @property string|null $institution_name
 * @property string|null $visitor_position
 * @property string|null $institution_type
 * @property string|null $notes
 * @property string|null $feedback_token
 * @property Carbon|null $arrived_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property string|null $meeting_result
 * @property string|null $follow_up
 * @property string|null $follow_up_status
 * @property Carbon|null $result_recorded_at
 * @property int|null $result_recorded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Visitor $visitor
 * @property-read Appointment|null $appointment
 * @property-read Staff $staff
 * @property-read Service $service
 * @property-read AssignmentLetter|null $assignmentLetter
 * @property-read Collection<int, VisitLog> $logs
 */
class Visit extends Model
{
    /** @use HasFactory<VisitFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'visits';

    protected $fillable = [
        'visitor_id',
        'appointment_id',
        'staff_id',
        'service_id',
        'team_id',
        'assigned_by',
        'assigned_at',
        'ticket_lifecycle_version',
        'registration_key',
        'registration_fingerprint',
        'ticket_issuance_id',
        'issued_team_id',
        'ticket_issued_at',
        'visit_source',
        'visit_status',
        'queue_date',
        'queue_type',
        'queue_number',
        'ticket_number',
        'institution_name',
        'visitor_position',
        'institution_type',
        'notes',
        'feedback_token',
        'arrived_at',
        'started_at',
        'completed_at',
        'meeting_result',
        'follow_up',
        'follow_up_status',
        'result_recorded_at',
        'result_recorded_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (Visit $visit) {
            if (empty($visit->feedback_token)) {
                $visit->feedback_token = Str::random(32);
            }
        });
        static::created(fn (Visit $visit) => app(LeadershipCorrespondenceService::class)->createFor($visit));
        static::updating(function (self $visit): void {
            if ($visit->getRawOriginal('ticket_issuance_id') !== null
                && $visit->isDirty(['ticket_number', 'ticket_issuance_id', 'issued_team_id', 'ticket_issued_at', 'queue_date', 'queue_number', 'service_id'])) {
                throw new \LogicException('Issued ticket snapshot is immutable.');
            }
        });
    }

    public function queueLabel(): string
    {
        if ($this->ticket_number === null && $this->queue_number === null) {
            return 'Registrasi '.strtoupper(substr($this->id, 0, 8));
        }

        if (! empty($this->ticket_number)) {
            return $this->ticket_number;
        }

        $prefix = $this->queue_type === 'appointment' ? 'B' : 'A';
        $teamCode = $this->relationLoaded('team') ? $this->team?->code : null;
        $num = str_pad((string) $this->queue_number, 2, '0', STR_PAD_LEFT);

        return $teamCode ? "{$prefix}-{$teamCode}-{$num}" : "{$prefix}-{$num}";
    }

    public function ticketNumber(): string
    {
        return $this->queueLabel();
    }

    public function ensureFeedbackToken(): string
    {
        if (empty($this->feedback_token)) {
            $this->feedback_token = Str::random(32);
            $this->saveQuietly();
        }

        return $this->feedback_token;
    }

    protected function casts(): array
    {
        return [
            'queue_date' => 'date:Y-m-d',
            'queue_number' => 'integer',
            'arrived_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'result_recorded_at' => 'datetime',
            'assigned_at' => 'datetime',
            'ticket_issued_at' => 'datetime',
        ];
    }

    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class, 'visitor_id', 'id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id', 'id')->withTrashed();
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_id', 'id');
    }

    public function resultRecorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'result_recorded_by');
    }

    public function leadershipCorrespondence(): HasOne
    {
        return $this->hasOne(LeadershipCorrespondence::class);
    }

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

    public function assignmentHistories(): MorphMany
    {
        return $this->morphMany(AssignmentHistory::class, 'assignable')->latest();
    }

    public function scopeAssignedTo(Builder $query, Staff|string $staff): Builder
    {
        return $query->where('staff_id', $staff instanceof Staff ? $staff->id : $staff);
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(Feedback::class, 'visit_id', 'id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(VisitLog::class, 'visit_id', 'id')->orderBy('created_at');
    }

    public function scopeSource(Builder $query, string $source): Builder
    {
        return $query->where('visit_source', $source);
    }

    public function scopeStatus(Builder $query, string $status): Builder
    {
        return $query->where('visit_status', $status);
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($search) {
            $q->where('notes', 'like', "%{$search}%")
                ->orWhere('meeting_result', 'like', "%{$search}%")
                ->orWhere('follow_up', 'like', "%{$search}%")
                ->orWhere('institution_name', 'like', "%{$search}%")
                ->orWhereHas('visitor', fn (Builder $visitorQuery) => $visitorQuery->where('name', 'like', "%{$search}%"))
                ->orWhereHas('service', fn (Builder $serviceQuery) => $serviceQuery->where('name', 'like', "%{$search}%"))
                ->orWhereHas('staff', fn (Builder $staffQuery) => $staffQuery->where('name', 'like', "%{$search}%"));
        });
    }
}
