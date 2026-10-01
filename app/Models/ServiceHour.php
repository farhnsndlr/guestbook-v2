<?php

namespace App\Models;

use Database\Factories\ServiceHourFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $day_of_week
 * @property string $day_name
 * @property bool $is_active
 * @property string $open_time
 * @property string $close_time
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ServiceHour extends Model
{
    /** @use HasFactory<ServiceHourFactory> */
    use HasFactory;

    protected $table = 'service_hours';

    protected $fillable = [
        'day_of_week',
        'day_name',
        'is_active',
        'open_time',
        'close_time',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Scope a query to only include active service hours.
     *
     * @param  Builder<ServiceHour>  $query
     * @return Builder<ServiceHour>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope ordered by day of week (1 = Monday to 7 = Sunday).
     *
     * @param  Builder<ServiceHour>  $query
     * @return Builder<ServiceHour>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('day_of_week', 'asc');
    }

    /**
     * Get the service hour configuration for a specific ISO-8601 day of week (1 = Monday .. 7 = Sunday).
     */
    public static function forDay(int $dayOfWeek): ?self
    {
        return static::where('day_of_week', $dayOfWeek)->first();
    }

    /**
     * Check if walk-in service is open at the given timestamp.
     *
     * @return array{
     *     is_open: bool,
     *     reason: string|null,
     *     message: string|null,
     *     current_schedule: self|null
     * }
     */
    public static function checkIsOpen(?DateTimeInterface $dateTime = null): array
    {
        $timezone = 'Asia/Jakarta';
        $now = $dateTime ? Carbon::parse($dateTime)->setTimezone($timezone) : now()->setTimezone($timezone);
        $dayOfWeek = (int) $now->dayOfWeekIso;
        $currentTime = $now->format('H:i:s');

        $schedule = static::forDay($dayOfWeek);

        if (! $schedule || ! $schedule->is_active) {
            $dayName = $schedule?->day_name ?: $now->translatedFormat('l');

            return [
                'is_open' => false,
                'reason' => "Layanan kunjungan langsung tidak beroperasi pada hari {$dayName}.",
                'message' => 'Jika Anda ingin mengatur kunjungan di luar jadwal layanan, Anda dapat mengajukan janji temu.',
                'current_schedule' => $schedule,
            ];
        }

        $openTime = strlen($schedule->open_time) === 5 ? $schedule->open_time.':00' : $schedule->open_time;
        $closeTime = strlen($schedule->close_time) === 5 ? $schedule->close_time.':00' : $schedule->close_time;

        if ($currentTime < $openTime) {
            $formattedOpen = substr($schedule->open_time, 0, 5);
            $formattedClose = substr($schedule->close_time, 0, 5);

            return [
                'is_open' => false,
                'reason' => "Layanan kunjungan langsung belum dibuka. Jam layanan hari ini: {$formattedOpen}–{$formattedClose} WIB.",
                'message' => 'Silakan datang kembali pada jam layanan operasional atau ajukan janji temu.',
                'current_schedule' => $schedule,
            ];
        }

        if ($currentTime > $closeTime || ($currentTime >= $closeTime && $closeTime <= '12:00:00')) {
            $formattedClose = substr($schedule->close_time, 0, 5);

            return [
                'is_open' => false,
                'reason' => "Layanan kunjungan langsung untuk hari ini sudah ditutup (pukul {$formattedClose} WIB).",
                'message' => 'Jika Anda tetap ingin melakukan kunjungan, Anda dapat mengajukan janji temu.',
                'current_schedule' => $schedule,
            ];
        }

        return [
            'is_open' => true,
            'reason' => null,
            'message' => null,
            'current_schedule' => $schedule,
        ];
    }

    /**
     * Get a human-readable summary of active schedules (e.g. "Senin–Kamis, 08.00–16.00 WIB").
     */
    public static function getActiveScheduleSummary(): string
    {
        $activeDays = static::active()->ordered()->get();

        if ($activeDays->isEmpty()) {
            return 'Layanan saat ini tidak aktif';
        }

        $dayNames = $activeDays->pluck('day_name')->all();
        $daysSummary = count($dayNames) > 1 && $activeDays->count() === 4 && $dayNames[0] === 'Senin' && $dayNames[3] === 'Kamis'
            ? 'Senin–Kamis'
            : implode(', ', $dayNames);

        $first = $activeDays->first();
        $open = substr($first->open_time, 0, 5);
        $close = substr($first->close_time, 0, 5);

        return "{$daysSummary}, {$open}–{$close} WIB";
    }
}
