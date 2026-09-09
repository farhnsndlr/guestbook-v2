<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

test('operational dashboards do not receive monitoring analytics', function (RoleName $role) {
    $user = User::factory()->create()->assignRole($role);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('analytics')
            ->missing('monitoringInsight')
            ->missing('feedbackByTeam'));
})->with([
    RoleName::ADMINISTRATOR,
    RoleName::FRONT_OFFICE,
    RoleName::STAFF,
]);
