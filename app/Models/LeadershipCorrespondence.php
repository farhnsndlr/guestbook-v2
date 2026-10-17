<?php

namespace App\Models;

use App\Enums\LeadershipCorrespondenceStatus;
use Database\Factories\LeadershipCorrespondenceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class LeadershipCorrespondence extends Model
{
    /** @use HasFactory<LeadershipCorrespondenceFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['visit_id', 'appointment_id', 'status', 'decision_reason', 'public_notes', 'response', 'public_response', 'internal_response', 'director_email', 'decided_by', 'submitted_at', 'decided_at'];

    public function setDirectorEmailAttribute(?string $value): void
    {
        $trimmed = filled($value) ? trim(strtolower($value)) : null;
        $this->attributes['director_email'] = filled($trimmed) ? $trimmed : null;
    }

    protected function casts(): array
    {
        return ['status' => LeadershipCorrespondenceStatus::class, 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $correspondence): void {
            if (($correspondence->visit_id === null) === ($correspondence->appointment_id === null)) {
                throw ValidationException::withMessages([
                    'subject' => 'Korespondensi pimpinan harus memiliki tepat satu kunjungan atau janji temu.',
                ]);
            }
        });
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
