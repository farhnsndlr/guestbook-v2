<?php

namespace App\Enums;

enum GoogleCalendarOutboxStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Dead = 'dead';
    case Superseded = 'superseded';
}
