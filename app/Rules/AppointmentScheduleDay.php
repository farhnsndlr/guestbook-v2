<?php

namespace App\Rules;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class AppointmentScheduleDay implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || empty($value)) {
            return;
        }

        try {
            $date = Carbon::parse($value, 'Asia/Jakarta')->setTimezone('Asia/Jakarta');
        } catch (\Throwable) {
            return;
        }

        // Carbon ISO day of week: 1 (Monday), 2 (Tuesday), 3 (Wednesday), 4 (Thursday), 5 (Friday), 6 (Saturday), 7 (Sunday)
        if (! in_array($date->dayOfWeekIso, [1, 2, 3, 4], true)) {
            $fail('Pertemuan hanya dapat dijadwalkan pada hari Senin–Kamis.');
        }
    }
}
