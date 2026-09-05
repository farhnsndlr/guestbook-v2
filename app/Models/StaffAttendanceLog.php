<?php

namespace App\Models;

use App\Enums\StaffAttendanceStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffAttendanceLog extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'staff_attendance_id',
        'previous_status',
        'new_status',
        'changed_by',
    ];

    protected function casts(): array
    {
        return [
            'previous_status' => StaffAttendanceStatus::class,
            'new_status' => StaffAttendanceStatus::class,
            'created_at' => 'datetime',
        ];
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(StaffAttendance::class, 'staff_attendance_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
