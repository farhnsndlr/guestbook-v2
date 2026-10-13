<?php

namespace App\Models;

use Database\Factories\InstitutionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Institution extends Model
{
    /** @use HasFactory<InstitutionFactory> */
    use HasFactory, HasUuids;

    protected $table = 'institutions';

    protected $fillable = [
        'name',
        'normalized_name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Institution $institution) {
            $institution->name = self::cleanName($institution->name);
            $institution->normalized_name = self::normalize($institution->name);
        });

        static::updating(function (Institution $institution) {
            if ($institution->isDirty('name')) {
                $institution->name = self::cleanName($institution->name);
                $institution->normalized_name = self::normalize($institution->name);
            }
        });
    }

    public static function cleanName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    public static function normalize(string $name): string
    {
        return mb_strtolower(self::cleanName($name), 'UTF-8');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
