<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;
use InvalidArgumentException;

class ServiceBreakService
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const BREAK_START = '12:00:00';

    public const BREAK_END = '13:00:00';

    public const BREAK_MESSAGE = 'Layanan sedang istirahat pada pukul 12.00–13.00 WIB. Silakan mencoba kembali setelah pukul 13.00 WIB.';

    public function currentDateTime(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE);
    }

    public function parseDateTime(CarbonInterface|DateTimeInterface|string|null $dateTime = null): CarbonImmutable
    {
        if ($dateTime === null) {
            return $this->currentDateTime();
        }

        if ($dateTime instanceof CarbonInterface) {
            return $dateTime->setTimezone(self::TIMEZONE)->toImmutable();
        }

        if ($dateTime instanceof DateTimeInterface) {
            return CarbonImmutable::instance($dateTime)->setTimezone(self::TIMEZONE);
        }

        return CarbonImmutable::parse($dateTime, self::TIMEZONE)->setTimezone(self::TIMEZONE);
    }

    public function isBreakTime(CarbonInterface|DateTimeInterface|string|null $dateTime = null): bool
    {
        $dt = $this->parseDateTime($dateTime);
        $time = $dt->format('H:i:s');

        return $time >= self::BREAK_START && $time < self::BREAK_END;
    }

    public function assertNotBreakTime(CarbonInterface|DateTimeInterface|string|null $dateTime = null): void
    {
        if ($this->isBreakTime($dateTime)) {
            throw new InvalidArgumentException($this->getBreakMessage());
        }
    }

    public function getBreakMessage(): string
    {
        return self::BREAK_MESSAGE;
    }
}
