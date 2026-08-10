<?php

namespace App\Enums;

enum IdentificationType: string
{
    case NIK = 'NIK';
    case NUPTK = 'NUPTK';

    /**
     * Get all values as an array.
     *
     * @return array<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
