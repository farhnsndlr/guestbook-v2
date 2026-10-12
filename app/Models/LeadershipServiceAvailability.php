<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadershipServiceAvailability extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'leadership_service_availabilities';

    protected $fillable = [
        'service_date',
        'status',
        'opened_by',
        'opened_at',
        'closed_by',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'service_date' => 'date:Y-m-d',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function deactivator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function getActivatedByAttribute(): ?int
    {
        return $this->opened_by;
    }

    public function getActivatedAtAttribute(): mixed
    {
        return $this->opened_at;
    }

    public function getDeactivatedByAttribute(): ?int
    {
        return $this->closed_by;
    }

    public function getDeactivatedAtAttribute(): mixed
    {
        return $this->closed_at;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
