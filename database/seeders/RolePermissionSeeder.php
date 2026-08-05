<?php

namespace Database\Seeders;

use App\Services\RbacService;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(RbacService $rbacService): void
    {
        $rbacService->syncRolesAndPermissions();
    }
}
