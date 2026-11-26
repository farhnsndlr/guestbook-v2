<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Carbon\Carbon;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

function quickStaff(Service $service, User $user): Staff
{
    $staff = Staff::factory()->create(['is_active' => true, 'user_id' => $user->id]);
    $staff->services()->attach($service->id);

    return $staff;
}

test('dashboard exposes approve capability on staff own pending appointment', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = quickStaff($service, $user);
    $visitor = Visitor::factory()->create();

    Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now(),
        'status' => 'Pending',
    ]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/index')
            ->has('latestAppointments.0.capabilities.can_approve')
            ->where('latestAppointments.0.capabilities.can_approve', true)
            ->where('latestAppointments.0.capabilities.can_reschedule', true)
        );
});

test('dashboard appointment start capability requires active non-deleted staff assigned to service', function (string $staffState) {
    $user = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $service = Service::factory()->create(['is_active' => true]);
    $staff = quickStaff($service, $user);

    if ($staffState === 'inactive') {
        $staff->update(['is_active' => false]);
    } elseif ($staffState === 'deleted') {
        $staff->delete();
    } elseif ($staffState === 'unrelated') {
        $staff->services()->detach($service);
    }

    Appointment::factory()->approved()->create([
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now(),
    ]);

    $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $response->assertInertia(function (Assert $page) use ($staffState) {
        $page->component('dashboard/index');

        if ($staffState === 'deleted') {
            $page->has('latestAppointments', 0);
        } else {
            $page->where('latestAppointments.0.capabilities.can_start', $staffState === 'active');
        }
    });
})->with(['active', 'inactive', 'deleted', 'unrelated']);

test('dashboard does not expose reschedule capability for non-pending appointment', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = quickStaff($service, $user);
    $visitor = Visitor::factory()->create();

    Appointment::factory()->approved()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now(),
    ]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/index')
            ->where('latestAppointments.0.capabilities.can_reschedule', false)
        );
});

test('dashboard does not expose approve capability for non-pending appointment', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = quickStaff($service, $user);
    $visitor = Visitor::factory()->create();

    Appointment::factory()->approved()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now(),
    ]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/index')
            ->where('latestAppointments.0.capabilities.can_approve', false)
        );
});

test('staff cannot quick-action appointment belonging to another staff', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $otherUser = User::factory()->create();
    $otherUser->assignRole(RoleName::STAFF->value);

    $service = Service::factory()->create(['is_active' => true]);
    $otherStaff = quickStaff($service, $otherUser);
    $visitor = Visitor::factory()->create();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $otherStaff->id,
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    $this->actingAs($user)
        ->post(route('appointments.approve', $appointment))
        ->assertForbidden();

    expect($appointment->fresh()->status)->toBe('Pending');
});

test('staff cannot quick-action visit belonging to another staff', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $otherUser = User::factory()->create();
    $otherUser->assignRole(RoleName::STAFF->value);

    $service = Service::factory()->create(['is_active' => true]);
    $otherStaff = quickStaff($service, $otherUser);
    $visitor = Visitor::factory()->create();

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $otherStaff->id,
        'service_id' => $service->id,
        'visit_status' => 'Created',
    ]);

    $this->actingAs($user)
        ->post(route('visits.verify', $visit))
        ->assertForbidden();

    expect($visit->fresh()->visit_status)->toBe('Created');
});

test('successful quick action changes state and marks related notification read', function () {
    Storage::fake('assignment-letters');

    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $service = Service::factory()->create(['is_active' => true]);
    $team = Team::factory()->create(['is_active' => true]);
    $team->services()->attach($service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $staff = quickStaff($service, $user);
    TeamMembership::factory()->create(['team_id' => $team->id, 'staff_id' => $staff->id, 'is_active' => true]);
    $visitor = Visitor::factory()->create();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'team_id' => $team->id,
        'staff_id' => $staff->id,
        'assigned_by' => $user->id,
        'assigned_at' => now(),
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    $path = "assignment-letters/quick-{$appointment->id}.pdf";
    Storage::disk('assignment-letters')->put($path, 'dummy pdf content');
    $appointment->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 512,
    ]);

    $notification = DatabaseNotification::forceCreate([
        'id' => (string) Str::uuid(),
        'type' => 'appointment.created',
        'notifiable_type' => User::class,
        'notifiable_id' => $user->id,
        'data' => [
            'title' => 'Janji Temu Baru',
            'message' => '',
            'url' => route('appointments.show', $appointment),
        ],
    ]);

    $this->actingAs($user)
        ->post(route('appointments.approve', $appointment))
        ->assertRedirect();

    expect($appointment->fresh()->status)->toBe('Approved');
    expect($notification->fresh()->read_at)->not->toBeNull();
    expect($user->fresh()->unreadNotifications()->count())->toBe(0);
});

test('invalid transition is rejected by workflow', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = quickStaff($service, $user);
    $visitor = Visitor::factory()->create();

    // Already approved — approve again is an invalid transition.
    $appointment = Appointment::factory()->approved()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);

    $this->actingAs($user)
        ->post(route('appointments.approve', $appointment))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect($appointment->fresh()->status)->toBe('Approved');
});

test('visit quick action verify is exposed on dashboard', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = quickStaff($service, $user);
    $visitor = Visitor::factory()->create();

    Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_status' => 'Created',
        'queue_date' => today('Asia/Jakarta'),
        'queue_type' => 'walk_in',
        'queue_number' => 1,
    ]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/index')
            ->has('latestVisits.0.capabilities.can_verify')
            ->where('latestVisits.0.capabilities.can_verify', true)
        );
});

test('staff can reschedule own pending appointment through existing endpoint', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = quickStaff($service, $user);
    $visitor = Visitor::factory()->create();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    $newSchedule = now()->next(Carbon::TUESDAY)->setTime(10, 0)->format('Y-m-d\TH:i');

    $this->actingAs($user)
        ->post(route('appointments.reschedule', $appointment), ['scheduled_at' => $newSchedule])
        ->assertRedirect()
        ->assertSessionHas('success');

    $fresh = $appointment->fresh();
    expect($fresh->scheduled_at->format('Y-m-d\TH:i'))->toBe($newSchedule)
        ->and($fresh->status)->toBe('Pending');
});

test('staff cannot reschedule appointment belonging to another staff', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $otherUser = User::factory()->create();
    $otherUser->assignRole(RoleName::STAFF->value);

    $service = Service::factory()->create(['is_active' => true]);
    $otherStaff = quickStaff($service, $otherUser);
    $visitor = Visitor::factory()->create();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $otherStaff->id,
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    $this->actingAs($user)
        ->post(route('appointments.reschedule', $appointment), ['scheduled_at' => now()->next(Carbon::TUESDAY)->setTime(10, 0)->format('Y-m-d\TH:i')])
        ->assertForbidden();

    expect($appointment->fresh()->scheduled_at->format('Y-m-d\TH:i'))->toBe($appointment->scheduled_at->format('Y-m-d\TH:i'));
});

test('reschedule with invalid schedule follows existing validation', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = quickStaff($service, $user);
    $visitor = Visitor::factory()->create();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    // Past date — rejected by the after:now rule.
    $this->actingAs($user)
        ->post(route('appointments.reschedule', $appointment), ['scheduled_at' => now()->subDays(1)->format('Y-m-d\TH:i')])
        ->assertSessionHasErrors('scheduled_at');

    expect($appointment->fresh()->status)->toBe('Pending');
});

test('reschedule marks related notification read and updates unread count', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = quickStaff($service, $user);
    $visitor = Visitor::factory()->create();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    $notification = DatabaseNotification::forceCreate([
        'id' => (string) Str::uuid(),
        'type' => 'appointment.created',
        'notifiable_type' => User::class,
        'notifiable_id' => $user->id,
        'data' => [
            'title' => 'Janji Temu Baru',
            'message' => '',
            'url' => route('appointments.show', $appointment),
        ],
    ]);

    $this->actingAs($user)
        ->post(route('appointments.reschedule', $appointment), ['scheduled_at' => now()->next(Carbon::TUESDAY)->setTime(10, 0)->format('Y-m-d\TH:i')])
        ->assertRedirect();

    expect($notification->fresh()->read_at)->not->toBeNull()
        ->and($user->fresh()->unreadNotifications()->count())->toBe(0);
});

test('visitor role is not exposed to internal notifications on dashboard', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard/visitor')
        );
});
