<?php

use App\Jobs\ProcessGoogleCalendarOutboxJob;
use App\Jobs\ReconcileGoogleCalendarJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('appointments:send-reminders')
    ->dailyAt('08:00')
    ->withoutOverlapping();

Schedule::job(new ProcessGoogleCalendarOutboxJob)
    ->everyMinute()
    ->withoutOverlapping();

Schedule::job(new ReconcileGoogleCalendarJob)
    ->hourly()
    ->withoutOverlapping();
