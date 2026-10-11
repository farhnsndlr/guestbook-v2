<?php

namespace App\Console\Commands;

use App\Services\RbacService;
use Illuminate\Console\Command;

class RbacSyncCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'rbac:sync';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Synchronize and seed roles, permissions, and their mappings safely and idempotently.';

    /**
     * Execute the console command.
     */
    public function handle(RbacService $rbacService): int
    {
        $this->info('Starting RBAC roles and permissions synchronization...');

        $rbacService->syncRolesAndPermissions();

        $this->info('RBAC synchronization completed successfully.');

        return self::SUCCESS;
    }
}
