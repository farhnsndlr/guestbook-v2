<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $visit_id
 * @property string|null $previous_status
 * @property string $new_status
 * @property string|null $remarks
 * @property string|null $actor_type
 * @property string|null $actor_id
 * @property Carbon $created_at
 * @property-read Visit $visit
 */
class VisitLog extends Model
{
    use HasUuids;

    protected $table = 'visit_logs';

    public $timestamps = false;

    protected $fillable = [
        'visit_id',
        'previous_status',
        'new_status',
        'remarks',
        'actor_type',
        'actor_id',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class, 'visit_id', 'id');
    }

    public function actor(): MorphTo
    {
        return $this->morphTo('actor');
    }
}
