<?php

namespace App\Models;

use App\Enums\GoogleCalendarOutboxOperation;
use App\Enums\GoogleCalendarOutboxStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoogleCalendarOutboxItem extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'appointment_id',
        'operation',
        'status',
        'idempotency_key',
        'payload',
        'attempts',
        'available_at',
        'processed_at',
        'claim_token',
        'lease_expires_at',
        'claim_generation',
        'last_error_code',
        'last_error_message',
    ];

    protected function casts(): array
    {
        return [
            'operation' => GoogleCalendarOutboxOperation::class,
            'status' => GoogleCalendarOutboxStatus::class,
            'payload' => 'array',
            'attempts' => 'integer',
            'claim_generation' => 'integer',
            'available_at' => 'datetime',
            'processed_at' => 'datetime',
            'lease_expires_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
