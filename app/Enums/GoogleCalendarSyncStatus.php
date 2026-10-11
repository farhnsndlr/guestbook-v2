<?php

namespace App\Enums;

enum GoogleCalendarSyncStatus: string
{
    case Synced = 'synced';
    case Pending = 'pending';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
