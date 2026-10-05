<?php

namespace App\Models;

use App\Enums\LeadershipCorrespondenceStatus;
use Database\Factories\LeadershipCorrespondenceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeadershipCorrespondence extends Model
{
    /** @use HasFactory<LeadershipCorrespondenceFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['visit_id', 'appointment_id', 'status', 'decision_reason', 'public_notes', 'response', 'decided_by', 'submitted_at', 'decided_at'];

    protected function casts(): array
    {
        return ['status' => LeadershipCorrespondenceStatus::class, 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function decisionActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(LeadershipCorrespondenceLog::class)->oldest('id');
    }

    public function subject(): Visit|Appointment
    {
        return $this->visit ?? $this->appointment;
    }
}
