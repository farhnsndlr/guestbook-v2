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
}
