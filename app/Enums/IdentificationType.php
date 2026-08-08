<?php

namespace App\Enums;

enum IdentificationType: string
{
    case KTP = 'KTP';
    case NIK = 'NIK';
    case NIDN = 'NIDN';
    case NUPTK = 'NUPTK';
    case PASSPORT = 'Paspor';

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
