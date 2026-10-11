<?php

namespace App\Jobs;

use App\Services\GoogleCalendar\GoogleCalendarOutboxWorker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessGoogleCalendarOutboxJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60;

    public function handle(GoogleCalendarOutboxWorker $worker): void
    {
        // Process next available eligible outbox item
        $item = $worker->claimNextEligible();

        if ($item !== null) {
            $worker->process($item);
        }
    }
}
