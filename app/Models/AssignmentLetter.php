<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $assignable_type
 * @property string $assignable_id
 * @property string $file_path
 * @property string $file_name
 * @property int $file_size
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Model|\Eloquent $assignable
 */
class AssignmentLetter extends Model
{
    use HasUuids, SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'assignment_letters';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'assignable_type',
        'assignable_id',
        'file_path',
        'file_name',
        'file_size',
    ];

    /**
     * Get the parent assignable model (Appointment or Visit).
     */
    public function assignable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Check if this letter belongs to an Appointment.
     */
    public function isForAppointment(): bool
    {
        return $this->assignable_type === 'App\Models\Appointment';
    }

    /**
     * Check if this letter belongs to a Visit.
     */
    public function isForVisit(): bool
    {
        return $this->assignable_type === 'App\Models\Visit';
    }
}
