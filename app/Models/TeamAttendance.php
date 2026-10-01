<?php

namespace App\Models;

use Database\Factories\TeamAttendanceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamAttendance extends Model
{
    /** @use HasFactory<TeamAttendanceFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['team_id', 'attendance_date', 'status', 'notes', 'recorded_by', 'updated_by', 'recorded_at'];

    protected function casts(): array
    {
        return ['attendance_date' => 'date:Y-m-d', 'recorded_at' => 'datetime'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class)->withTrashed();
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
