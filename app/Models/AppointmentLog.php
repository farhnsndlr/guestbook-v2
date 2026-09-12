<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $appointment_id
 * @property string $previous_status
 * @property string $new_status
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $started_at
 * @property string|null $previous_staff_id
 * @property string|null $new_staff_id
 * @property string|null $remarks
 * @property string|null $actor_type
 * @property string|null $actor_id
 * @property Carbon $created_at
 * @property-read Appointment $appointment
 * @property-read Staff|null $previousStaff
 * @property-read Staff|null $newStaff
 */
class AppointmentLog extends Model
{
    use HasUuids;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'appointment_logs';

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'appointment_id',
        'previous_status',
        'new_status',
        'scheduled_at',
        'started_at',
        'previous_staff_id',
        'new_staff_id',
        'remarks',
        'actor_type',
        'actor_id',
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
            'started_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Get the appointment this log belongs to.
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id', 'id');
    }

    public function previousStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'previous_staff_id')->withTrashed();
    }

    public function newStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'new_staff_id')->withTrashed();
    }

    /**
     * Get the actor that performed the action.
     */
    public function actor(): MorphTo
    {
        return $this->morphTo('actor');
    }
}
