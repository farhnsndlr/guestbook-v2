<?php

namespace App\Models;

use Database\Factories\FeedbackFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $visit_id
 * @property string|null $appointment_id
 * @property int $rating
 * @property string|null $comment
 * @property Carbon $submitted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Visit|null $visit
 * @property-read Appointment|null $appointment
 */
class Feedback extends Model
{
    /** @use HasFactory<FeedbackFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'feedback';

    protected $fillable = [
        'visit_id',
        'appointment_id',
        'rating',
        'comment',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class, 'visit_id', 'id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function (Builder $sub) use ($search) {
            $sub->where('comment', 'like', "%{$search}%")
                ->orWhereHas('visit.visitor', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
                ->orWhereHas('visit.service', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
                ->orWhereHas('visit.staff', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
                ->orWhereHas('appointment.visitor', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
                ->orWhereHas('appointment.service', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"))
                ->orWhereHas('appointment.staff', fn (Builder $q) => $q->where('name', 'like', "%{$search}%"));
        });
    }
}
