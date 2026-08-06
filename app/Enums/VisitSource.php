<?php

namespace App\Enums;

enum VisitSource: string
{
    case WALK_IN = 'Walk-in';
    case APPOINTMENT = 'Appointment';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
