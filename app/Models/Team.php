<?php

namespace App\Models;

use Database\Factories\TeamFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property string|null $leader_staff_id
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Team extends Model
{
    /** @use HasFactory<TeamFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'teams';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'description',
        'leader_staff_id',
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

    protected static function booted(): void
    {
        static::updating(function (self $team): void {
            if ($team->isDirty('is_active') && ! $team->is_active) {
                $team->guardOwnership();
            }
        });
        static::deleting(fn (self $team) => $team->guardOwnership());
    }

    private function guardOwnership(): void
    {
        if (Service::query()->where('owner_team_id', $this->id)->exists()) {
            throw ValidationException::withMessages([
                'team_id' => 'Ganti owner layanan sebelum menonaktifkan atau menghapus tim.',
            ]);
        }
    }

    /** @return HasMany<TeamAttendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(TeamAttendance::class);
    }

    /** @return HasMany<TeamMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(TeamMembership::class);
    }

    /** @return BelongsToMany<Staff> */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class, 'team_memberships')->withPivot(['id', 'is_active', 'is_leader', 'joined_at', 'left_at'])->withTimestamps();
    }

    /** @return BelongsToMany<Staff> */
    public function activeStaff(): BelongsToMany
    {
        return $this->staff()->wherePivot('is_active', true)->where('staff.is_active', true)->whereNull('staff.deleted_at');
    }

    /** @return HasOne<TeamMembership, $this> */
    public function leaderMembership(): HasOne
    {
        return $this->hasOne(TeamMembership::class)->where('is_active', true)->where('is_leader', true);
    }

    /** @return BelongsToMany<Staff> */
    public function leader(): BelongsToMany
    {
        return $this->activeStaff()->wherePivot('is_leader', true);
    }

    /** @return BelongsToMany<Service> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'team_service')->withPivot(['id', 'is_active'])->withTimestamps();
    }

    /** @return BelongsToMany<Service> */
    public function activeServices(): BelongsToMany
    {
        return $this->services()->wherePivot('is_active', true)->where('services.is_active', true)->whereNull('services.deleted_at');
    }

    /**
     * Scope a query to only include active teams.
     *
     * @param  Builder<Team>  $query
     * @return Builder<Team>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to search teams by name, code, or description.
     *
     * @param  Builder<Team>  $query
     * @return Builder<Team>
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
}
