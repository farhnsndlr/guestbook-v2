<?php

namespace App\Models;

use Database\Factories\LeadershipCorrespondenceLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LeadershipCorrespondenceLog extends Model
{
    /** @use HasFactory<LeadershipCorrespondenceLogFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = ['leadership_correspondence_id', 'event', 'from_status', 'to_status', 'actor_id', 'reason', 'public_notes', 'response', 'public_response', 'internal_response'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Leadership correspondence logs are immutable.'));
        static::deleting(fn () => throw new LogicException('Leadership correspondence logs are immutable.'));
    }

    public function correspondence(): BelongsTo
    {
        return $this->belongsTo(LeadershipCorrespondence::class, 'leadership_correspondence_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
