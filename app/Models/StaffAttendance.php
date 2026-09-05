<?php

namespace App\Models;

use App\Enums\StaffAttendanceStatus;
use Database\Factories\StaffAttendanceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffAttendance extends Model
{
    /** @use HasFactory<StaffAttendanceFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'staff_id',
        'attendance_date',
        'status',
        'recorded_by',
        'recorded_at',
        'updated_by',
    ];

    protected static function booted(): void
    {
        static::created(function (self $attendance): void {
            $attendance->logs()->create([
                'new_status' => $attendance->status,
                'changed_by' => $attendance->recorded_by,
            ]);
        });

        static::updated(function (self $attendance): void {
            if ($attendance->wasChanged('status')) {
                $attendance->logs()->create([
                    'previous_status' => $attendance->getOriginal('status'),
                    'new_status' => $attendance->status,
                    'changed_by' => $attendance->updated_by,
                ]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'status' => StaffAttendanceStatus::class,
            'recorded_at' => 'datetime',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(StaffAttendanceLog::class);
    }
}
