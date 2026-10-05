<?php

return [
    'enabled' => env('GOOGLE_CALENDAR_ENABLED', false),
    'client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
    'client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
    'organizer_email' => env('GOOGLE_CALENDAR_ORGANIZER_EMAIL'),
    'calendar_id' => env('GOOGLE_CALENDAR_ID'),
    'timezone' => env('GOOGLE_CALENDAR_TIMEZONE', 'Asia/Jakarta'),
    'location' => env('GOOGLE_CALENDAR_LOCATION', ''),
];
