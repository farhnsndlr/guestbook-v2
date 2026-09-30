<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\User;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

test('administrator filters integrated service monitoring by service and search', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $matching = Service::factory()->create(['name' => 'Layanan Unik Monitoring', 'is_active' => true]);
    Service::factory()->create(['name' => 'Layanan Lain', 'is_active' => true]);

    $this->actingAs($admin)->get(route('service-monitoring.index', [
        'service_id' => $matching->id,
        'search' => 'Unik',
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('service-monitoring/index')
        ->where('filters.service_id', $matching->id)
        ->where('filters.search', 'Unik'));
});

test('invalid monitoring service filter is rejected safely', function (string $serviceId) {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);

    $this->actingAs($admin)->get(route('service-monitoring.index', ['service_id' => $serviceId]))
        ->assertSessionHasErrors('service_id');
})->with(['not-a-uuid', '00000000-0000-4000-8000-000000000000']);

test('feedback management remains integrated and legacy delete route remains absent', function () {
    expect(Route::has('feedback.destroy'))->toBeFalse()
        ->and(Route::has('feedback.index'))->toBeFalse();

    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $this->actingAs($admin)->get('/feedback')->assertRedirect(route('service-monitoring.index'));
});
