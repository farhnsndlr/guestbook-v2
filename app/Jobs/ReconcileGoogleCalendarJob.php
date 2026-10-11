<?php

namespace App\Jobs;

use App\Services\GoogleCalendar\GoogleCalendarReconciliationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ReconcileGoogleCalendarJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public function __construct(
        public int $chunkSize = 50,
    ) {}

    public function handle(GoogleCalendarReconciliationService $service): void
    {
        $service->reconcile($this->chunkSize);
    }
}
