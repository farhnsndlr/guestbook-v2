<?php

namespace App\Console\Commands;

use App\Services\AppointmentReminderService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendAppointmentReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'appointments:send-reminders {--date= : The target appointment date to send reminders for (YYYY-MM-DD), default tomorrow}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send H-1 email reminders for upcoming active appointments to visitors and assigned staff.';

    /**
     * Execute the console command.
     */
    public function handle(AppointmentReminderService $reminderService): int
    {
        $dateOption = $this->option('date');
        $targetDate = $dateOption ? Carbon::parse($dateOption) : null;

        $targetDateDisplay = ($targetDate ?? Carbon::today(config('app.timezone') ?: 'Asia/Jakarta')->addDay())->toDateString();
        $this->info("Processing appointment reminders for schedule date: {$targetDateDisplay}");

        $stats = $reminderService->sendReminders($targetDate);

        $this->table(
            ['Metric', 'Count'],
            [
                ['Eligible Appointments Found', $stats['total']],
                ['Visitor Reminders Sent', $stats['visitor_sent']],
                ['Staff Reminders Sent', $stats['staff_sent']],
                ['Visitor Skipped (No email)', $stats['visitor_skipped']],
                ['Staff Skipped (No linked user)', $stats['staff_skipped']],
                ['Mail Delivery Failures', $stats['failed']],
            ]
        );

        return self::SUCCESS;
    }
}
