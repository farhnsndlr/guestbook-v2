<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

function staffVisitorUser(?Staff $staff = null): User
{
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $staff?->update(['user_id' => $user->id]);

    return $user;
}

function assignedVisit(Visitor $visitor, Staff $staff, Service $service): Visit
{
    return Visit::factory()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id]);
}

test('staff visitor directory and detail remain scoped to linked profile', function () {
    $service = Service::factory()->create();
    $staffA = Staff::factory()->create();
    $staffB = Staff::factory()->create();
    $userA = staffVisitorUser($staffA);
    $userB = staffVisitorUser($staffB);
    $visitorA = Visitor::factory()->create(['name' => 'Visitor Khusus A']);
    $visitorB = Visitor::factory()->create(['name' => 'Visitor Khusus B']);
    $shared = Visitor::factory()->create(['name' => 'Visitor Bersama']);
    $unassigned = Visitor::factory()->create(['name' => 'Visitor Tanpa Penugasan']);
    $visitA = assignedVisit($visitorA, $staffA, $service);
    assignedVisit($visitorB, $staffB, $service);
    $sharedVisitA = assignedVisit($shared, $staffA, $service);
    $sharedVisitB = assignedVisit($shared, $staffB, $service);
    Appointment::factory()->create(['visitor_id' => $shared->id, 'staff_id' => $staffA->id, 'service_id' => $service->id]);

    $this->actingAs($userA)->get(route('staff-visitors.index'))->assertInertia(fn (Assert $page) => $page
        ->component('staff-visitors/index')
        ->has('visitors.data', 2)
        ->where('visitors.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([$visitorA->id, $shared->id])->sort()->values()->all()));

    $this->actingAs($userA)->get(route('staff-visitors.index', ['staff_id' => $staffB->id]))->assertSessionHasErrors('staff_id');
    $this->actingAs($userB)->get(route('staff-visitors.show', $visitorA))->assertNotFound();
    $this->actingAs($userA)->get(route('staff-visitors.show', $shared))->assertInertia(fn (Assert $page) => $page
        ->component('visitors/show')
        ->where('can.update', false)
        ->where('can.delete', false)
        ->where('can.viewIdentity', false)
        ->where('visits.data.0.id', $sharedVisitA->id)
        ->missing('visitor.identification_number'));

    expect($visitA->staff_id)->toBe($staffA->id)
        ->and($sharedVisitB->staff_id)->toBe($staffB->id)
        ->and($unassigned->exists)->toBeTrue();
});

test('search and pagination operate after staff scope', function () {
    $service = Service::factory()->create();
    $staffA = Staff::factory()->create();
    $staffB = Staff::factory()->create();
    $userA = staffVisitorUser($staffA);

    foreach (range(1, 11) as $index) {
        assignedVisit(Visitor::factory()->create(['name' => "Scoped {$index}"]), $staffA, $service);
    }
    assignedVisit(Visitor::factory()->create(['name' => 'Scoped Other Staff']), $staffB, $service);

    $this->actingAs($userA)->get(route('staff-visitors.index'))->assertInertia(fn (Assert $page) => $page
        ->has('visitors.data', 10)
        ->where('visitors.total', 11));
    $this->actingAs($userA)->get(route('staff-visitors.index', ['search' => 'Scoped Other Staff']))->assertInertia(fn (Assert $page) => $page
        ->has('visitors.data', 0)
        ->where('visitors.total', 0));
});

test('last activity sorting is null safe stable and scoped to staff', function () {
    $service = Service::factory()->create();
    $staffA = Staff::factory()->create();
    $staffB = Staff::factory()->create();
    $userA = staffVisitorUser($staffA);
    $visitOnly = Visitor::factory()->create(['name' => 'Visit Only']);
    $appointmentOnly = Visitor::factory()->create(['name' => 'Appointment Only']);
    $newVisit = Visitor::factory()->create(['name' => 'New Visit']);
    $newAppointment = Visitor::factory()->create(['name' => 'New Appointment']);
    $sameTimeA = Visitor::factory()->create(['name' => 'Same A']);
    $sameTimeB = Visitor::factory()->create(['name' => 'Same B']);
    $base = now()->subDays(10);

    Visit::factory()->create(['visitor_id' => $visitOnly->id, 'staff_id' => $staffA->id, 'service_id' => $service->id, 'arrived_at' => $base->copy()->addDay()]);
    Appointment::factory()->create(['visitor_id' => $appointmentOnly->id, 'staff_id' => $staffA->id, 'service_id' => $service->id, 'scheduled_at' => $base->copy()->addDays(2)]);
    Appointment::factory()->create(['visitor_id' => $newVisit->id, 'staff_id' => $staffA->id, 'service_id' => $service->id, 'scheduled_at' => $base->copy()->addDays(3)]);
    Visit::factory()->create(['visitor_id' => $newVisit->id, 'staff_id' => $staffA->id, 'service_id' => $service->id, 'arrived_at' => $base->copy()->addDays(5)]);
    Visit::factory()->create(['visitor_id' => $newAppointment->id, 'staff_id' => $staffA->id, 'service_id' => $service->id, 'arrived_at' => $base->copy()->addDays(4)]);
    Appointment::factory()->create(['visitor_id' => $newAppointment->id, 'staff_id' => $staffA->id, 'service_id' => $service->id, 'scheduled_at' => $base->copy()->addDays(6)]);
    foreach ([$sameTimeA, $sameTimeB] as $visitor) {
        Visit::factory()->create(['visitor_id' => $visitor->id, 'staff_id' => $staffA->id, 'service_id' => $service->id, 'arrived_at' => $base->copy()->addDays(7)]);
    }
    Visit::factory()->create(['visitor_id' => $visitOnly->id, 'staff_id' => $staffB->id, 'service_id' => $service->id, 'arrived_at' => now()->addYear()]);
    Visit::factory()->count(2)->create(['visitor_id' => $newVisit->id, 'staff_id' => $staffA->id, 'service_id' => $service->id, 'arrived_at' => $base->copy()->addDays(4)]);

    $latest = $this->actingAs($userA)->get(route('staff-visitors.index', ['sort_by' => 'last_activity_at', 'sort_direction' => 'desc']))->assertOk()->viewData('page')['props']['visitors']['data'];
    $oldest = $this->actingAs($userA)->get(route('staff-visitors.index', ['sort_by' => 'last_activity_at', 'sort_direction' => 'asc']))->assertOk()->viewData('page')['props']['visitors']['data'];

    expect(collect($latest)->pluck('id')->all())
        ->toBe(collect($latest)->sortByDesc('last_activity_at')->pluck('id')->all())
        ->and(collect($oldest)->pluck('id')->all())
        ->toBe(collect($oldest)->sortBy('last_activity_at')->pluck('id')->all())
        ->and(collect($latest)->where('id', $visitOnly->id)->first()['last_activity_type'])->toBe('visit')
        ->and(collect($latest)->where('id', $appointmentOnly->id)->first()['last_activity_type'])->toBe('appointment')
        ->and(collect($latest)->where('id', $newVisit->id)->first()['last_activity_type'])->toBe('visit')
        ->and(collect($latest)->where('id', $newAppointment->id)->first()['last_activity_type'])->toBe('appointment')
        ->and(collect($latest)->where('id', $newVisit->id))->toHaveCount(1)
        ->and(collect($latest)->where('id', $visitOnly->id)->first()['last_activity_at'])->not->toContain((string) now()->addYear()->year);
});

test('staff without profile receives safe empty list and cannot open detail', function () {
    $user = staffVisitorUser();
    $visitor = Visitor::factory()->create();

    $this->actingAs($user)->get(route('staff-visitors.index'))->assertInertia(fn (Assert $page) => $page->has('visitors.data', 0));
    $this->actingAs($user)->get(route('staff-visitors.show', $visitor))->assertNotFound();
});

test('admin front office and guests cannot use staff visitor endpoint', function () {
    $visitor = Visitor::factory()->create();
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $this->get(route('staff-visitors.index'))->assertRedirect(route('login'));
    $this->actingAs($admin)->get(route('staff-visitors.index'))->assertForbidden();
    $this->actingAs($frontOffice)->get(route('staff-visitors.show', $visitor))->assertForbidden();
    $this->actingAs($admin)->get(route('visitors.index'))->assertOk();
    $this->actingAs($frontOffice)->get(route('visitors.index'))->assertOk();
});
