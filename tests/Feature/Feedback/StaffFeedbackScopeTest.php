<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Support\Facades\Route;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

test('legacy feedback management and deletion routes remain unavailable', function () {
    expect(Route::has('feedback.index'))->toBeFalse()
        ->and(Route::has('feedback.show'))->toBeFalse()
        ->and(Route::has('feedback.destroy'))->toBeFalse();
});

test('legacy feedback url redirects internal users to monitoring', function () {
    foreach ([RoleName::ADMINISTRATOR, RoleName::FRONT_OFFICE] as $role) {
        $user = User::factory()->create()->assignRole($role->value);
        $this->actingAs($user)->get('/feedback')->assertRedirect(route('service-monitoring.index'));
    }
});

test('visitor uses owned feedback route instead of legacy feedback management', function () {
    $user = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->get('/feedback')->assertRedirect(route('service-monitoring.index'));
    $this->actingAs($user)->get(route('visitor.feedback.index'))->assertOk();
});

test('staff has no administrator monitoring access', function () {
    $user = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create(['user_id' => $user->id]);
    $ownService = Service::factory()->create(['is_active' => true]);
    $otherService = Service::factory()->create(['is_active' => true]);
    $staff->services()->attach($ownService);

    $this->actingAs($user)->get(route('service-monitoring.show', $ownService))->assertForbidden();
    $this->actingAs($user)->get(route('service-monitoring.show', $otherService))->assertForbidden();
});
