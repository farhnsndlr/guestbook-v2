<?php

namespace App\Services\GoogleCalendar;

class GoogleCalendarReconciliationReport
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(
        public string $startedAt,
        public ?string $finishedAt = null,
        public int $checkedCount = 0,
        public int $consistentCount = 0,
        public int $driftCount = 0,
        public int $outboxScheduledCount = 0,
        public int $reconnectRequiredCount = 0,
        public int $transientErrorCount = 0,
        public int $permanentErrorCount = 0,
        public array $errors = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'started_at' => $this->startedAt,
            'finished_at' => $this->finishedAt,
            'checked_count' => $this->checkedCount,
            'consistent_count' => $this->consistentCount,
            'drift_count' => $this->driftCount,
            'outbox_scheduled_count' => $this->outboxScheduledCount,
            'reconnect_required_count' => $this->reconnectRequiredCount,
            'transient_error_count' => $this->transientErrorCount,
            'permanent_error_count' => $this->permanentErrorCount,
            'errors' => $this->errors,
        ];
    }
}
