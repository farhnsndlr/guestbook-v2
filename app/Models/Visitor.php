<?php

namespace App\Models;

use Database\Factories\VisitorFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $gender
 * @property string $phone
 * @property string|null $email
 * @property-read string|null $contact_email
 * @property string|null $address
 * @property string|null $identification_type
 * @property string|null $identification_number
 * @property string|null $institution_name
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User|null $user
 */
class Visitor extends Model
{
    /** @use HasFactory<VisitorFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'visitors';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $appends = ['contact_email'];

    protected $fillable = [
        'user_id',
        'name',
        'gender',
        'phone',
        'email',
        'address',
        'institution_name',
        'identification_type',
        'identification_number',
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
        static::saved(function (self $visitor): void {
            if ($visitor->user_id) {
                if ($visitor->wasChanged(['name', 'email'])) {
                    $syncData = [
                        'name' => $visitor->name,
                    ];
                    if ($visitor->email) {
                        $syncData['email'] = $visitor->email;
                    }

                    if ($visitor->relationLoaded('user') && $visitor->user) {
                        $visitor->user->updateQuietly($syncData);
                    } else {
                        User::where('id', $visitor->user_id)->update($syncData);
                    }
                } elseif ($visitor->wasChanged('user_id')) {
                    $user = $visitor->relationLoaded('user') && $visitor->user
                        ? $visitor->user
                        : User::find($visitor->user_id);

                    if ($user) {
                        $visitor->updateQuietly([
                            'name' => $user->name,
                            'email' => $user->email ?: $visitor->email,
                        ]);
                    }
                }
            }
        });
    }

    /**
     * Get visitor name, falling back to linked user name if visitor name is empty.
     */
    public function getNameAttribute(?string $value): ?string
    {
        if (filled($value)) {
            return $value;
        }

        if (! $this->relationLoaded('user')) {
            return $value;
        }

        $user = $this->getRelation('user');

        if (! $user || ! array_key_exists('name', $user->getAttributes())) {
            return $value;
        }

        return $user->getAttribute('name');
    }

    public function setEmailAttribute(?string $value): void
    {
        $normalized = strtolower(trim((string) $value));
        $this->attributes['email'] = $normalized === '' ? null : $normalized;
    }

    /**
     * Resolve contact email without silently querying linked user.
     * Callers needing legacy fallback must eager-load user.
     */
    public function getContactEmailAttribute(): ?string
    {
        $email = $this->attributes['email'] ?? null;

        if (filled($email)) {
            return strtolower(trim((string) $email));
        }

        if (! $this->relationLoaded('user')) {
            return null;
        }

        $user = $this->getRelation('user');

        if (! $user || ! array_key_exists('email', $user->getAttributes())) {
            return null;
        }

        $fallbackEmail = $user->getAttribute('email');

        if (! filled($fallbackEmail)) {
            return null;
        }

        return strtolower(trim((string) $fallbackEmail));
    }

    /**
     * Get the user account associated with this visitor.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'visitor_id');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class, 'visitor_id');
    }

    /**
     * Determine whether the visitor profile is complete enough to create appointments.
     *
     * A registered visitor must provide identity details and institution before
     * they can schedule an appointment. Derived from required fields rather than
     * a stored flag, so no profile_completed boolean is needed.
     */
    public function isProfileComplete(): bool
    {
        return (bool) ($this->gender
            && $this->identification_type
            && $this->identification_number
            && $this->institution_name
            && $this->address);
    }

    /**
     * Scope a query to only include active visitors.
     *
     * @param  Builder<Visitor>  $query
     * @return Builder<Visitor>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to search visitors by name, email, phone, or identification number.
     *
     * @param  Builder<Visitor>  $query
     * @return Builder<Visitor>
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('identification_number', 'like', "%{$search}%")
                ->orWhereHas('user', function (Builder $uq) use ($search) {
                    $uq->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
        });
    }
}
