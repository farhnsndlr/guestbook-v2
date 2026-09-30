<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

test('legacy visitor queue routes remain unavailable', function () {
    expect(Route::has('visits.enqueue'))->toBeFalse()
        ->and(Route::has('visits.check-in'))->toBeFalse()
        ->and(Route::has('visits.waiting'))->toBeFalse();
});

test('public walk-in remains unassigned and cannot enter service workflow', function () {
    $user = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);
    $service = Service::factory()->create(['is_active' => true]);
    $visit = Visit::factory()->walkIn()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'staff_id' => null,
        'visit_status' => 'Created',
        'queue_number' => null,
    ]);
    $frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);

    $this->actingAs($frontOffice)->post(route('visits.verify', $visit))->assertSessionHas('error');
    $this->post(route('visits.start-service', $visit))->assertSessionHas('error');
    $this->post(route('visits.complete', $visit))->assertSessionHas('error');

    expect($visit->fresh()->visit_status)->toBe('Created')
        ->and($visit->fresh()->staff_id)->toBeNull();
});

test('assigned visit follows active workflow without legacy queue actions', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service);
    $visit = Visit::factory()->walkIn()->create([
        'service_id' => $service->id,
        'staff_id' => $staff->id,
        'visit_status' => 'Created',
    ]);
    $frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);

    $this->actingAs($frontOffice)->post(route('visits.verify', $visit))->assertRedirect();
    expect($visit->fresh()->visit_status)->toBe('Verified');
});
