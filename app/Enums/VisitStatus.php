<?php

namespace App\Enums;

enum VisitStatus: string
{
    case CREATED = 'Created';
    case VERIFIED = 'Verified';
    case CHECKED_IN = 'Checked-in';
    case WAITING = 'Waiting';
    case IN_SERVICE = 'In Service';
    case COMPLETED = 'Completed';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
