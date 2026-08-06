<?php

namespace App\Enums;

enum AppointmentStatus: string
{
    case PENDING = 'Pending';
    case APPROVED = 'Approved';
    case REJECTED = 'Rejected';
    case RESCHEDULED = 'Rescheduled';
    case CANCELLED = 'Cancelled';
    case NO_SHOW = 'No Show';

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
