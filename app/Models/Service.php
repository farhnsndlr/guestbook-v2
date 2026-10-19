<?php

namespace App\Models;

use App\Enums\ServiceWorkflowType;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property bool $is_active
 * @property ServiceWorkflowType $workflow_type
 * @property int|null $default_duration_minutes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'services';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'queue_prefix',
        'description',
        'is_active',
        'workflow_type',
        'default_duration_minutes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'workflow_type' => ServiceWorkflowType::class,
            'default_duration_minutes' => 'integer',
        ];
    }

    /**
     * Get the staff members assigned to this service.
     *
     * @return BelongsToMany<Staff>
     */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class, 'staff_service', 'service_id', 'staff_id')
            ->using(StaffService::class)
            ->withTimestamps();
    }

    public function ownerTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'owner_team_id');
    }

    /** @return BelongsToMany<Team> */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_service')->withPivot(['id', 'is_active'])->withTimestamps();
    }

    /** @return BelongsToMany<Team> */
    public function activeTeams(): BelongsToMany
    {
        return $this->teams()->wherePivot('is_active', true)->where('teams.is_active', true)->whereNull('teams.deleted_at');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * Scope a query to only include active services.
     *
     * @param  Builder<Service>  $query
     * @return Builder<Service>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to search services by name or code.
     *
     * @param  Builder<Service>  $query
     * @return Builder<Service>
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%");
        });
    }

    public function isLeadershipCorrespondence(): bool
    {
        $attributes = $this->getAttributes();
        if (array_key_exists('workflow_type', $attributes) && $this->workflow_type === ServiceWorkflowType::LeadershipCorrespondence) {
            return true;
        }

        if (array_key_exists('code', $attributes) && (strcasecmp($this->code, 'KORESPONDENSI-PIMPINAN') === 0 || strcasecmp($this->code, 'leadership-correspondence') === 0)) {
            return true;
        }

        return false;
    }
}
