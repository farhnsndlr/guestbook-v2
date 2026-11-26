<?php

namespace App\Console\Commands;

use App\Services\LeadershipWalkInReconciliationService;
use Illuminate\Console\Command;

class ReconcileCompletedLeadershipVisitsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'visits:reconcile-leadership-completed {--apply : Apply updates instead of running a dry-run audit}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Audit or idempotently reconcile Walk-in visits whose LeadershipCorrespondence is Completed while visit_status is not Completed.';

    /**
     * Execute the console command.
     */
    public function handle(LeadershipWalkInReconciliationService $service): int
    {
        $dryRun = ! (bool) $this->option('apply');
        $result = $service->reconcile($dryRun);
        $mode = $dryRun ? 'DRY-RUN' : 'APPLIED';

        $this->info("[{$mode}] Found {$result['scanned']} out-of-sync Walk-in leadership visit(s); eligible/reconciled: {$result['reconciled']}; skipped (missing historical timestamp): {$result['skipped_missing_timestamp']}.");

        return self::SUCCESS;
    }
}
