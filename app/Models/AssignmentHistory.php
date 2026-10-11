<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AssignmentHistory extends Model
{
    use HasUuids;

    protected $fillable = [
        'previous_team_id',
        'new_team_id',
        'previous_staff_id',
        'new_staff_id',
        'action',
        'reason',
        'assigned_by',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $history): never {
            throw new \LogicException('Assignment history is immutable.');
        });

        static::deleting(function (self $history): never {
            throw new \LogicException('Assignment history is immutable.');
        });
    }

    public function assignable(): MorphTo
    {
        return $this->morphTo();
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function previousTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'previous_team_id')->withTrashed();
    }

    public function newTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'new_team_id')->withTrashed();
    }

    public function previousStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'previous_staff_id')->withTrashed();
    }

    public function newStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'new_staff_id')->withTrashed();
    }
}
