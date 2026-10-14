<?php

namespace App\Models;

use Database\Factories\StaffFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
 * @property string|null $position_id
 * @property int|null $user_id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Position|null $position
 * @property-read User|null $user
 * @property-read Collection<int, Service> $services
 */
class Staff extends Model
{
    /** @use HasFactory<StaffFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'staff';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'position_id',
        'user_id',
        'name',
        'email',
        'phone',
        'is_active',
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
        ];
    }

    /**
     * Get the position of this staff.
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'position_id', 'id');
    }

    /**
     * Get the user account associated with this staff.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * Get the services assigned to this staff member.
     *
     * @return BelongsToMany<Service>
     */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'staff_service', 'staff_id', 'service_id')
            ->using(StaffService::class)
            ->withTimestamps();
    }

    /** @return HasMany<TeamMembership, $this> */
    public function teamMemberships(): HasMany
    {
        return $this->hasMany(TeamMembership::class);
    }

    /** @return BelongsToMany<Team> */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_memberships')->withPivot(['id', 'is_active', 'is_leader', 'joined_at', 'left_at'])->withTimestamps();
    }

    /** @return BelongsToMany<Team> */
    public function activeTeams(): BelongsToMany
    {
        return $this->teams()->wherePivot('is_active', true)->where('teams.is_active', true)->whereNull('teams.deleted_at');
    }

    /**
     * Get attendance records for this staff member.
     *
     * @return HasMany<StaffAttendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(StaffAttendance::class);
    }

    /**
     * Scope a query to only include active staff.
     *
     * @param  Builder<Staff>  $query
     * @return Builder<Staff>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to search staff by name or email.
     *
     * @param  Builder<Staff>  $query
     * @return Builder<Staff>
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        return $query->where(function (Builder $q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%");
        });
    }

    /**
     * Resolve email for staff, prioritizing linked User email over Staff email.
     * Returns null if no valid email is found.
     */
    public function resolveEmail(): ?string
    {
        $email = $this->relationLoaded('user')
            ? ($this->user?->email ?? $this->email)
            : ($this->user()->value('email') ?? $this->email);

        $filtered = filter_var($email, FILTER_VALIDATE_EMAIL);

        return $filtered !== false ? (string) $filtered : null;
    }
}
