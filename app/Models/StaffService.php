<?php

namespace App\Models;

use Database\Factories\StaffServiceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $staff_id
 * @property string $service_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Staff $staff
 * @property-read Service $service
 */
class StaffService extends Pivot
{
    /** @use HasFactory<StaffServiceFactory> */
    use HasFactory, HasUuids;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'staff_service';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'staff_id',
        'service_id',
    ];

    /**
     * Get the staff for this assignment.
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id', 'id');
    }

    /**
     * Get the service for this assignment.
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class, 'service_id', 'id');
    }
}
