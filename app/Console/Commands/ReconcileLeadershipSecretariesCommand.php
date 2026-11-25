<?php

namespace App\Console\Commands;

use App\Services\UserEnrollmentService;
use Illuminate\Console\Command;

class ReconcileLeadershipSecretariesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'users:reconcile-sekpri';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Ensure Sekretaris Pimpinan accounts are linked to Staff profiles and active SEKPRI team memberships.';

    /**
     * Execute the console command.
     */
    public function handle(UserEnrollmentService $enrollment): int
    {
        $result = $enrollment->reconcileLeadershipSecretaries();

        $this->info("Processed {$result['processed']} Sekretaris Pimpinan accounts; linked {$result['staff_linked']} staff profiles; verified {$result['memberships_synced']} SEKPRI memberships.");

        return self::SUCCESS;
    }
}
