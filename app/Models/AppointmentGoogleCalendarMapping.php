<?php

namespace App\Models;

use App\Enums\GoogleCalendarSyncStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentGoogleCalendarMapping extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'appointment_id',
        'calendar_id',
        'google_event_id',
        'sync_status',
        'last_synced_at',
        'last_error_code',
        'last_error_message',
    ];

    protected function casts(): array
    {
        return [
            'sync_status' => GoogleCalendarSyncStatus::class,
            'payload_revision' => 'integer',
            'last_synced_at' => 'datetime',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
