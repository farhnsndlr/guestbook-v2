<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Services\RbacService;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('admin gets 403 on specific route', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    // See if the admin hitting /janji-temu gets 403
    $response = $this->actingAs($admin)->get('/janji-temu');
    echo "\nAdmin hitting /janji-temu gets: ".$response->getStatusCode()."\n";
});
