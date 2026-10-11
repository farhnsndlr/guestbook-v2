<?php

namespace App\Enums;

enum GoogleCalendarOutboxOperation: string
{
    case Upsert = 'upsert';
    case Cancel = 'cancel';
}
