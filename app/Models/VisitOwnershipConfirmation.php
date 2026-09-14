<?php

namespace App\Models;

use Database\Factories\VisitOwnershipConfirmationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitOwnershipConfirmation extends Model
{
    /** @use HasFactory<VisitOwnershipConfirmationFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['visit_id', 'email', 'token_hash', 'expires_at', 'confirmed_at', 'confirmed_by'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
