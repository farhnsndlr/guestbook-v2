<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

/**
 * Build a Staff-role user linked to the given Staff profile.
 */
function isolationStaffUser(Staff $profile): User
{
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $profile->update(['user_id' => $user->id]);

    return $user;
}

function isolationSetup(): array
{
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true, 'code' => 'ISOLATION', 'queue_prefix' => 'SI']);

    $staffA = Staff::factory()->create(['is_active' => true]);
    $staffB = Staff::factory()->create(['is_active' => true]);
    $staffA->services()->attach($service->id);
    $staffB->services()->attach($service->id);

    $appointmentB = Appointment::factory()->create([
        'scheduled_at' => today('Asia/Jakarta')->setHour(10),
        'visitor_id' => $visitor->id,
        'staff_id' => $staffB->id,
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    $visitB = Visit::factory()->create([
        'created_at' => today('Asia/Jakarta')->setHour(10),
        'visitor_id' => $visitor->id,
        'staff_id' => $staffB->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    return [$staffA, $staffB, $appointmentB, $visitB];
}

test('staff a cannot view staff b appointment', function () {
    [$staffA, , $appointmentB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $this->actingAs($userA)->get(route('appointments.show', $appointmentB))->assertForbidden();
});

test('staff a cannot update staff b appointment', function () {
    [$staffA, , $appointmentB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $this->actingAs($userA)->put(route('appointments.update', $appointmentB), [
        'staff_id' => $appointmentB->staff_id,
        'service_id' => $appointmentB->service_id,
        'scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
    ])->assertForbidden();
});

test('staff a cannot delete staff b appointment', function () {
    [$staffA, , $appointmentB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $this->actingAs($userA)->delete(route('appointments.destroy', $appointmentB))->assertForbidden();
});

test('staff a cannot run any workflow on staff b appointment', function () {
    [$staffA, , $appointmentB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $workflowActions = ['approve', 'reject', 'reschedule', 'cancel', 'no-show'];

    foreach ($workflowActions as $action) {
        $payload = match ($action) {
            'reject' => ['reason' => 'tidak sesuai'],
            'reschedule' => ['scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i')],
            default => [],
        };

        $this->actingAs($userA)
            ->post(route("appointments.{$action}", $appointmentB), $payload)
            ->assertForbidden();

        expect($appointmentB->fresh()->status)->toBe('Pending');
    }
});

test('staff a cannot access staff b visit', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $this->actingAs($userA)->get(route('visits.show', $visitB))->assertForbidden();
});

test('staff a cannot access a visitor related only to staff b', function () {
    [$staffA, , $appointmentB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $this->actingAs($userA)
        ->get(route('visitors.show', $appointmentB->visitor_id))
        ->assertForbidden();
});

test('staff visitor detail exposes only history assigned to that staff', function () {
    [$staffA, $staffB] = isolationSetup();
    $userA = isolationStaffUser($staffA);
    $service = $staffA->services->first();
    $visitor = Visitor::factory()->create([
        'identification_type' => 'NIK',
        'identification_number' => '3273012345678901',
    ]);

    $appointmentA = Appointment::factory()->create([
        'scheduled_at' => today('Asia/Jakarta')->setHour(10),
        'visitor_id' => $visitor->id,
        'staff_id' => $staffA->id,
        'service_id' => $service->id,
    ]);
    $appointmentB = Appointment::factory()->create([
        'scheduled_at' => today('Asia/Jakarta')->setHour(10),
        'visitor_id' => $visitor->id,
        'staff_id' => $staffB->id,
        'service_id' => $service->id,
    ]);
    $visitA = Visit::factory()->create([
        'created_at' => today('Asia/Jakarta')->setHour(10),
        'visitor_id' => $visitor->id,
        'staff_id' => $staffA->id,
        'service_id' => $service->id,
    ]);
    $visitB = Visit::factory()->create([
        'created_at' => today('Asia/Jakarta')->setHour(10),
        'visitor_id' => $visitor->id,
        'staff_id' => $staffB->id,
        'service_id' => $service->id,
    ]);
    $feedbackA = Feedback::factory()->create(['visit_id' => $visitA->id]);
    $feedbackB = Feedback::factory()->create(['visit_id' => $visitB->id]);

    $response = $this->actingAs($userA)->get(route('visitors.show', $visitor));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('visitors/show')
        ->has('appointments.data', 1)
        ->where('appointments.data.0.id', $appointmentA->id)
        ->has('visits.data', 1)
        ->where('visits.data.0.id', $visitA->id)
        ->has('feedback.data', 1)
        ->where('feedback.data.0.id', $feedbackA->id)
        ->missing('visitor.user_id')
        ->missing('visitor.identification_type')
        ->missing('visitor.identification_number'));

    $props = $response->viewData('page')['props'];
    expect(collect($props['appointments']['data'])->pluck('id'))->not->toContain($appointmentB->id)
        ->and(collect($props['visits']['data'])->pluck('id'))->not->toContain($visitB->id)
        ->and(collect($props['feedback']['data'])->pluck('id'))->not->toContain($feedbackB->id);
});

test('staff a cannot update staff b visit', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $this->actingAs($userA)->put(route('visits.update', $visitB), [
        'staff_id' => $visitB->staff_id,
        'service_id' => $visitB->service_id,
    ])->assertForbidden();
});

test('staff a cannot run any workflow on staff b visit', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $workflowActions = ['verify', 'start-service', 'complete'];

    foreach ($workflowActions as $action) {
        $this->actingAs($userA)
            ->post(route("visits.{$action}", $visitB))
            ->assertForbidden();

        expect($visitB->fresh()->visit_status)->toBe('Created');
    }
});

test('staff sees only own appointments in the list', function () {
    [$staffA, , $appointmentB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $appointmentA = Appointment::factory()->create([
        'scheduled_at' => today('Asia/Jakarta')->setHour(10),
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'status' => 'Pending',
    ]);

    $response = $this->actingAs($userA)->get(route('appointments.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('appointments/index')
        ->has('appointments.data', 1)
        ->where('appointments.data.0.id', $appointmentA->id));
    $this->assertNotContains($appointmentB->id, $response->viewData('page')['props']['appointments']['data'] ?? []);
});

test('appointment index query parameters cannot bypass staff ownership', function () {
    [$staffA, , $appointmentB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $appointmentA = Appointment::factory()->create([
        'scheduled_at' => today('Asia/Jakarta')->setHour(10),
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'status' => 'Pending',
        'purpose' => 'UNIQUE_OWN',
    ]);
    $appointmentB->update(['purpose' => 'UNIQUE_OTHER']);

    $bypasses = [
        ['staff_id' => $appointmentB->staff_id],
        ['search' => 'UNIQUE_OTHER'],
        ['status' => 'Pending'],
        ['page' => 2],
    ];

    foreach ($bypasses as $params) {
        $response = $this->actingAs($userA)->get(route('appointments.index', $params));
        $response->assertOk();
        $this->assertNotContains($appointmentB->id, $response->viewData('page')['props']['appointments']['data'] ?? []);
    }

    // Own search still resolves within scope.
    $own = $this->actingAs($userA)->get(route('appointments.index', ['search' => 'UNIQUE_OWN']));
    $own->assertInertia(fn ($page) => $page->has('appointments.data', 1)->where('appointments.data.0.id', $appointmentA->id));
});

test('unlinked staff gets empty appointment and visit indexes', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    [, , $appointmentB, $visitB] = isolationSetup();

    $appointments = $this->actingAs($user)->get(route('appointments.index'));
    $appointments->assertOk();
    $appointments->assertInertia(fn ($page) => $page->has('appointments.data', 0));

    $visits = $this->actingAs($user)->get(route('visits.index'));
    $visits->assertOk();
    $visits->assertInertia(fn ($page) => $page->has('visits.data', 0));

    $this->assertNotContains($appointmentB->id, $appointments->viewData('page')['props']['appointments']['data'] ?? []);
    $this->assertNotContains($visitB->id, $visits->viewData('page')['props']['visits']['data'] ?? []);
});

test('staff can view and mutate own appointment', function () {
    Storage::fake('assignment-letters');

    [$staffA] = isolationSetup();
    $userA = isolationStaffUser($staffA);
    $service = $staffA->services->first();
    $team = Team::factory()->create(['is_active' => true]);
    $team->services()->attach($service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    TeamMembership::factory()->create(['team_id' => $team->id, 'staff_id' => $staffA->id, 'is_active' => true]);

    $appointmentA = Appointment::factory()->create([
        'scheduled_at' => today('Asia/Jakarta')->setHour(10),
        'visitor_id' => Visitor::factory()->create()->id,
        'team_id' => $team->id,
        'staff_id' => $staffA->id,
        'assigned_by' => $userA->id,
        'assigned_at' => now(),
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);
    $path = "assignment-letters/iso-appt-{$appointmentA->id}.pdf";
    Storage::disk('assignment-letters')->put($path, 'dummy pdf content');
    $appointmentA->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 512,
    ]);

    $this->actingAs($userA)->get(route('appointments.show', $appointmentA))->assertOk();
    $this->actingAs($userA)
        ->post(route('appointments.approve', $appointmentA))
        ->assertSessionHas('success');
    expect($appointmentA->fresh()->status)->toBe('Approved');
});

test('staff sees only own visits in the list', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $visitA = Visit::factory()->create([
        'created_at' => today('Asia/Jakarta')->setHour(10),
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    $response = $this->actingAs($userA)->get(route('visits.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('visits/index')
        ->has('visits.data', 1)
        ->where('visits.data.0.id', $visitA->id));
    $this->assertNotContains($visitB->id, $response->viewData('page')['props']['visits']['data'] ?? []);
});

test('staff cannot find staff b visit through search', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $visitA = Visit::factory()->create([
        'created_at' => today('Asia/Jakarta')->setHour(10),
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
        'notes' => 'UNIQUE_A',
    ]);
    $visitB->update(['notes' => 'UNIQUE_B']);

    $response = $this->actingAs($userA)->get(route('visits.index', ['search' => 'UNIQUE_B']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('visits/index')
        ->has('visits.data', 0));
    $this->assertNotContains($visitB->id, $response->viewData('page')['props']['visits']['data'] ?? []);

    $responseOwn = $this->actingAs($userA)->get(route('visits.index', ['search' => 'UNIQUE_A']));
    $responseOwn->assertInertia(fn ($page) => $page
        ->has('visits.data', 1)
        ->where('visits.data.0.id', $visitA->id));
});

test('staff_id query cannot bypass staff ownership', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $response = $this->actingAs($userA)->get(route('visits.index', ['staff_id' => $staffA->id]));

    $response->assertOk();
    $this->assertNotContains($visitB->id, $response->viewData('page')['props']['visits']['data'] ?? []);

    // A staff A user trying to view staff B's visits must still only see their own.
    $responseB = $this->actingAs($userA)->get(route('visits.index', ['staff_id' => $visitB->staff_id]));
    $responseB->assertOk();
    $this->assertNotContains($visitB->id, $responseB->viewData('page')['props']['visits']['data'] ?? []);
});

test('status and source filtering cannot bypass staff ownership', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    // staff B visit is Created + Walk-in. Filter to that exact combo; staff A must get nothing.
    $response = $this->actingAs($userA)->get(route('visits.index', [
        'visit_status' => 'Created',
        'visit_source' => 'Walk-in',
    ]));

    $response->assertOk();
    $this->assertNotContains($visitB->id, $response->viewData('page')['props']['visits']['data'] ?? []);
});

test('sorting cannot bypass staff ownership', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $response = $this->actingAs($userA)->get(route('visits.index', ['sort_by' => 'created_at', 'sort_direction' => 'asc']));

    $response->assertOk();
    $this->assertNotContains($visitB->id, $response->viewData('page')['props']['visits']['data'] ?? []);
});

test('pagination cannot expose staff b visits', function () {
    [$staffA, , , $visitB] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    // Create 12 own visits so pagination actually spills onto page 2.
    Visit::factory()->count(12)->create([
        'created_at' => today('Asia/Jakarta')->setHour(10),
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    foreach ([1, 2, 3] as $page) {
        $response = $this->actingAs($userA)->get(route('visits.index', ['page' => $page]));
        $response->assertOk();
        $this->assertNotContains($visitB->id, $response->viewData('page')['props']['visits']['data'] ?? []);
    }

    $page2 = $this->actingAs($userA)->get(route('visits.index', ['page' => 2]));
    $page2->assertInertia(fn ($page) => $page->has('visits.data', 2));
});

test('staff without linked profile gets an empty visit list', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    [, , , $visitB] = isolationSetup();

    $response = $this->actingAs($user)->get(route('visits.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('visits/index')
        ->has('visits.data', 0));
});

test('front office retains global visit list', function () {
    [, , , $visitB] = isolationSetup();
    $user = User::factory()->create();
    $user->assignRole(RoleName::FRONT_OFFICE->value);

    $this->actingAs($user)->get(route('visits.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('visits.data', 1));
});

test('staff can view and mutate own visit', function () {
    Storage::fake('assignment-letters');

    [$staffA] = isolationSetup();
    $userA = isolationStaffUser($staffA);
    $service = $staffA->services->first();
    $team = Team::factory()->create(['is_active' => true]);
    $team->services()->attach($service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    TeamMembership::factory()->create(['team_id' => $team->id, 'staff_id' => $staffA->id, 'is_active' => true]);
    TeamAttendance::factory()->create([
        'team_id' => $team->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $visitA = Visit::factory()->create([
        'created_at' => today('Asia/Jakarta')->setHour(10),
        'visitor_id' => Visitor::factory()->create()->id,
        'team_id' => $team->id,
        'staff_id' => $staffA->id,
        'assigned_by' => $userA->id,
        'assigned_at' => now(),
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);
    $path = "assignment-letters/iso-visit-{$visitA->id}.pdf";
    Storage::disk('assignment-letters')->put($path, 'dummy pdf content');
    $visitA->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 512,
    ]);

    $this->actingAs($userA)->get(route('visits.show', $visitA))->assertOk();
    $this->actingAs($userA)
        ->post(route('visits.verify', $visitA))
        ->assertSessionHas('success');
    expect($visitA->fresh()->visit_status)->toBe('Verified');
});

test('staff user without linked profile cannot access any appointment or visit', function () {
    [, , $appointmentB, $visitB] = isolationSetup();
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $this->actingAs($user)->get(route('appointments.show', $appointmentB))->assertForbidden();
    $this->actingAs($user)->get(route('visits.show', $visitB))->assertForbidden();
});

test('administrator retains global appointment and visit access', function () {
    Storage::fake('assignment-letters');

    [, $staffB, $appointmentB, $visitB] = isolationSetup();
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $team = Team::factory()->create(['is_active' => true]);
    $team->services()->attach($appointmentB->service_id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    TeamMembership::factory()->create(['team_id' => $team->id, 'staff_id' => $staffB->id, 'is_active' => true]);
    $appointmentB->update([
        'team_id' => $team->id,
        'assigned_by' => $admin->id,
        'assigned_at' => now(),
    ]);
    $path = "assignment-letters/iso-admin-{$appointmentB->id}.pdf";
    Storage::disk('assignment-letters')->put($path, 'dummy pdf content');
    $appointmentB->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 512,
    ]);

    $this->actingAs($admin)->get(route('visitors.index'))->assertOk();
    $this->actingAs($admin)->get(route('visitors.show', $appointmentB->visitor_id))->assertOk();
    $this->actingAs($admin)->get(route('appointments.show', $appointmentB))->assertOk();
    $this->actingAs($admin)->get(route('visits.show', $visitB))->assertOk();
    $this->actingAs($admin)->post(route('appointments.approve', $appointmentB))->assertSessionHas('success');
});

test('staff cannot delete any visit, including own', function () {
    [$staffA] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $visitA = Visit::factory()->create([
        'created_at' => today('Asia/Jakarta')->setHour(10),
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    $this->actingAs($userA)->delete(route('visits.destroy', $visitA))->assertForbidden();
    $this->assertDatabaseHas('visits', ['id' => $visitA->id]);
});

test('index can props match the capability contract per role', function () {
    [$staffA] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    // Staff uses reception/service workflow, not administrative update/delete.
    $this->actingAs($userA)->get(route('visits.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.create', false)
            ->where('can.update', false)
            ->where('can.delete', false)
            ->has('staff', 0));

    // Administrator: all.
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $this->actingAs($admin)->get(route('visits.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.create', true)
            ->where('can.update', true)
            ->where('can.delete', true));

});

test('staff cannot administratively update own visit', function () {
    [$staffA] = isolationSetup();
    $userA = isolationStaffUser($staffA);

    $visitA = Visit::factory()->create([
        'created_at' => today('Asia/Jakarta')->setHour(10),
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id,
        'service_id' => $staffA->services->first()->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    $this->actingAs($userA)->put(route('visits.update', $visitA), [
        'staff_id' => $visitA->staff_id,
        'service_id' => $visitA->service_id,
    ])->assertForbidden();
    $this->actingAs($userA)->put(route('visits.update', $visitA), [
        'staff_id' => $visitA->staff_id,
        'service_id' => $visitA->service_id,
        'notes' => 'diubah',
    ])->assertForbidden();
});
