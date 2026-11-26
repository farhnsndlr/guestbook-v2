<?php

use App\Enums\LeadershipCorrespondenceStatus;
use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\LeadershipCorrespondenceService;
use App\Services\RbacService;
use Database\Seeders\LeadershipServiceSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    fake()->unique(true);
    $this->seed([PermissionSeeder::class, RoleSeeder::class, RolePermissionSeeder::class, LeadershipServiceSeeder::class]);
    app(RbacService::class)->syncRolesAndPermissions();
    Storage::fake('assignment-letters');

    $this->admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $this->frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE);
    $this->visitorUser = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $this->visitor = Visitor::factory()->create(['user_id' => $this->visitorUser->id]);
    $this->unauthorizedUser = User::factory()->create(); // No role, no permissions
});

/*
|--------------------------------------------------------------------------
| Visit Detail Tests
|--------------------------------------------------------------------------
*/

test('visit detail normal returns 200', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $team = Team::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $team->services()->attach($service, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $team->staff()->attach($staff->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $staff->services()->attach($service->id);

    $visit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $service->id,
        'team_id' => $team->id,
        'staff_id' => $staff->id,
        'assigned_at' => now(),
        'assigned_by' => $this->admin->id,
        'visit_status' => 'Created',
    ]);

    $response = $this->actingAs($this->admin)->get(route('visits.show', $visit));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('visits/show')
        ->has('visit')
        ->has('milestones')
    );
});

test('visit detail with strict mode active and assigned team returns 200 without lazy loading violation', function () {
    expect(Model::preventsLazyLoading())->toBeTrue();

    $service = Service::factory()->create(['is_active' => true]);
    $team = Team::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $team->services()->attach($service, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $team->staff()->attach($staff->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $visit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $service->id,
        'team_id' => $team->id,
        'staff_id' => $staff->id,
        'assigned_at' => now(),
        'assigned_by' => $this->admin->id,
        'visit_status' => 'Created',
    ]);

    // Test as Admin
    $adminResponse = $this->actingAs($this->admin)->get(route('visits.show', $visit));
    $adminResponse->assertOk();
    $adminResponse->assertInertia(fn (Assert $page) => $page
        ->component('visits/show')
        ->where('visit.id', $visit->id)
        ->where('assignment.team.id', $team->id)
    );

    // Test as Registered Visitor (team/staff internals remain hidden)
    $visitorUser = $this->visitor->user;
    $visitorResponse = $this->actingAs($visitorUser)->get(route('visits.show', $visit));
    $visitorResponse->assertOk();
    $visitorResponse->assertInertia(fn (Assert $page) => $page
        ->component('visits/show')
        ->where('visit.id', $visit->id)
        ->where('visit.service.id', $service->id)
        ->missing('visit.team')
        ->missing('visit.staff')
    );
});

test('visit detail opened by front office is not 500', function () {
    $visit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'visit_status' => 'Created',
    ]);

    $response = $this->actingAs($this->frontOffice)->get(route('visits.show', $visit));

    expect($response->status())->not->toBe(500);
    $response->assertOk();
});

test('appointment detail opened by front office is not 500', function () {
    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'status' => 'Pending',
    ]);

    $response = $this->actingAs($this->frontOffice)->get(route('appointments.show', $appointment));

    expect($response->status())->not->toBe(500);
    $response->assertOk();
});

test('visit detail with legacy null timestamp is not 500', function () {
    $visit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'visit_status' => 'Created',
        'started_at' => null,
        'completed_at' => null,
        'arrived_at' => null,
    ]);

    // Force created_at to null directly in database to test defensive milestone handling
    DB::table('visits')->where('id', $visit->id)->update(['created_at' => null]);

    $response = $this->actingAs($this->admin)->get(route('visits.show', $visit));

    expect($response->status())->not->toBe(500);
    $response->assertOk();
});

test('visit detail unauthorized returns 403', function () {
    $visit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
    ]);

    $response = $this->actingAs($this->unauthorizedUser)->get(route('visits.show', $visit));

    $response->assertForbidden();
});

test('visit detail random uuid returns 404', function () {
    $randomUuid = (string) Str::uuid();

    $response = $this->actingAs($this->admin)->get("/visits/{$randomUuid}");

    $response->assertNotFound();
});

/*
|--------------------------------------------------------------------------
| Appointment Detail Tests
|--------------------------------------------------------------------------
*/

test('appointment detail normal returns 200', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $team = Team::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $team->services()->attach($service, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $team->staff()->attach($staff->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $staff->services()->attach($service->id);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $service->id,
        'team_id' => $team->id,
        'staff_id' => $staff->id,
        'assigned_at' => now(),
        'assigned_by' => $this->admin->id,
        'status' => 'Pending',
    ]);

    $response = $this->actingAs($this->admin)->get(route('appointments.show', $appointment));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('appointments/show')
        ->has('appointment')
        ->has('milestones')
    );
});

test('appointment detail with null service is not 500', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    // Soft delete service so $appointment->service resolves to null
    $service->delete();

    $response = $this->actingAs($this->admin)->get(route('appointments.show', $appointment));

    expect($response->status())->not->toBe(500);
    $response->assertOk();
});

test('appointment detail with legacy broken relation reference is not 500', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    try {
        // SQLite allows PRAGMA foreign_keys change outside of active transaction.
        // Force RefreshDatabase to rebuild the in-memory DB afterward so nothing leaks.
        DB::commit();
        DB::statement('PRAGMA foreign_keys = OFF');
        DB::table('appointments')->where('id', $appointment->id)->update([
            'team_id' => (string) Str::uuid(),
            'staff_id' => (string) Str::uuid(),
            'assigned_at' => now(),
        ]);
        DB::statement('PRAGMA foreign_keys = ON');

        $response = $this->actingAs($this->admin)->get(route('appointments.show', $appointment));

        expect($response->status())->not->toBe(500);
        $response->assertOk();
    } finally {
        DB::statement('PRAGMA foreign_keys = ON');
        DB::disconnect();
        RefreshDatabaseState::$migrated = false;
        RefreshDatabaseState::$inMemoryConnections = [];
    }
});

test('appointment detail unauthorized returns 403', function () {
    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
    ]);

    $response = $this->actingAs($this->unauthorizedUser)->get(route('appointments.show', $appointment));

    $response->assertForbidden();
});

test('appointment detail random uuid returns 404', function () {
    $randomUuid = (string) Str::uuid();

    $response = $this->actingAs($this->admin)->get("/appointments/{$randomUuid}");

    $response->assertNotFound();
});

/*
|--------------------------------------------------------------------------
| Leadership Correspondence & Visit Lifecycle Decoupling Tests
|--------------------------------------------------------------------------
*/

test('completed leadership correspondence does not change visit status and UI distinguishes statuses', function () {
    $secretary = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY);
    $service = Service::where('code', 'KORESPONDENSI-PIMPINAN')->sole();

    $appointment = Appointment::factory()->for($service)->create([
        'status' => 'Approved',
    ]);
    $linkedVisit = Visit::factory()->for($service)->create([
        'appointment_id' => $appointment->id,
        'visit_source' => 'Appointment',
        'visit_status' => 'Created',
    ]);

    $correspondence = $appointment->leadershipCorrespondence;
    expect($correspondence)->not->toBeNull();

    $workflow = app(LeadershipCorrespondenceService::class);
    $workflow->verify($correspondence, $secretary);
    $workflow->verify($correspondence->fresh(), $secretary);
    $workflow->approve($correspondence, $secretary);
    $workflow->forwardToLeadership($correspondence, $secretary);
    $workflow->recordResponse($correspondence, $secretary, 'Tanggapan publik', 'Tanggapan internal');
    $workflow->complete($correspondence, $secretary);

    $freshCorrespondence = $correspondence->fresh();

    // Assert appointment correspondence is Completed while visit & appointment statuses remain decoupled
    expect($freshCorrespondence->status)->toBe(LeadershipCorrespondenceStatus::Completed)
        ->and($linkedVisit->fresh()->visit_status)->toBe('Created')
        ->and($appointment->fresh()->status)->toBe('Approved');

    // UI show renders appointment correspondence completed independently
    $this->actingAs($secretary)->get("/leadership-correspondences/{$correspondence->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('leadership-correspondences/show')
            ->where('correspondence.status', 'Completed')
            ->where('is_walk_in_visit', false)
        );

    // Walk-in visit keeps its correspondence administrative lifecycle blocked and status decoupled
    $walkInVisit = Visit::factory()->for($service)->create([
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);
    $walkInCorrespondence = $walkInVisit->leadershipCorrespondence;
    expect(fn () => $workflow->verify($walkInCorrespondence, $secretary))
        ->toThrow(AuthorizationException::class);
    expect($walkInVisit->fresh()->visit_status)->toBe('Created');

    $this->actingAs($secretary)->get("/leadership-correspondences/{$walkInCorrespondence->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('leadership-correspondences/show')
            ->where('correspondence.status', 'Submitted')
            ->where('correspondence.visit.visit_status', 'Created')
            ->where('is_walk_in_visit', true)
        );
});

/*
|--------------------------------------------------------------------------
| Strict Mode Eager Loading Regression Tests
|--------------------------------------------------------------------------
*/

test('appointment detail with assigned team, service, and staff returns 200 without lazy loading violation', function () {
    expect(Model::preventsLazyLoading())->toBeTrue();

    $service = Service::factory()->create(['is_active' => true]);
    $team = Team::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $team->services()->attach($service, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $team->staff()->attach($staff->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $service->id,
        'team_id' => $team->id,
        'staff_id' => $staff->id,
        'assigned_at' => now(),
        'assigned_by' => $this->admin->id,
        'status' => 'Pending',
    ]);

    // Admin access
    $adminResponse = $this->actingAs($this->admin)->get(route('appointments.show', $appointment));
    $adminResponse->assertOk();
    $adminResponse->assertInertia(fn (Assert $page) => $page
        ->component('appointments/show')
        ->where('appointment.id', $appointment->id)
        ->where('assignment.team.id', $team->id)
        ->where('assignment.staff.id', $staff->id)
    );

    // Front office access
    $foResponse = $this->actingAs($this->frontOffice)->get(route('appointments.show', $appointment));
    $foResponse->assertOk();

    // Registered visitor access
    $visitorResponse = $this->actingAs($this->visitor->user)->get(route('appointments.show', $appointment));
    $visitorResponse->assertOk();
    $visitorResponse->assertInertia(fn (Assert $page) => $page
        ->component('appointments/visitor/show')
        ->where('appointment.id', $appointment->id)
        ->where('appointment.service.id', $service->id)
    );
});

test('dashboard queue and latest visits with assigned visit returns 200 without lazy loading violation', function () {
    expect(Model::preventsLazyLoading())->toBeTrue();

    $today = now('Asia/Jakarta');
    $service = Service::factory()->create(['is_active' => true]);
    $team = Team::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $team->services()->attach($service, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $team->staff()->attach($staff->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $visit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $service->id,
        'team_id' => $team->id,
        'staff_id' => $staff->id,
        'assigned_at' => $today,
        'assigned_by' => $this->admin->id,
        'visit_status' => 'Created',
        'visit_source' => 'Walk-in',
        'appointment_id' => null,
        'arrived_at' => $today,
        'queue_date' => $today->toDateString(),
        'queue_number' => 1,
    ]);

    // Admin dashboard loads latestVisits and queue
    $adminResponse = $this->actingAs($this->admin)->get(route('dashboard', ['date' => $today->toDateString()]));
    $adminResponse->assertOk();
    $adminResponse->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/index')
        ->has('latestVisits')
        ->has('queue.items')
    );

    // Front office dashboard loads latestVisits and queue
    $foResponse = $this->actingAs($this->frontOffice)->get(route('dashboard', ['date' => $today->toDateString()]));
    $foResponse->assertOk();
    $foResponse->assertInertia(fn (Assert $page) => $page
        ->component('dashboard/index')
        ->has('latestVisits')
        ->has('queue.items')
    );
});

/*
|--------------------------------------------------------------------------
| Critical Bug Regression Tests (Task 4)
|--------------------------------------------------------------------------
*/

test('get visits create as administrator and front office returns 200 with required inertia props', function () {
    expect(Model::preventsLazyLoading())->toBeTrue();

    // Administrator
    $adminResponse = $this->actingAs($this->admin)->get(route('visits.create'));
    $adminResponse->assertOk();
    $adminResponse->assertInertia(fn (Assert $page) => $page
        ->component('visits/create')
        ->has('services')
        ->has('staff')
        ->has('visitDate')
        ->has('visitors')
    );

    // Front Office
    $foResponse = $this->actingAs($this->frontOffice)->get(route('visits.create'));
    $foResponse->assertOk();
    $foResponse->assertInertia(fn (Assert $page) => $page
        ->component('visits/create')
        ->has('services')
        ->has('staff')
        ->has('visitDate')
        ->has('visitors')
    );

    // Partial reload when service is selected
    $service = Service::factory()->create(['is_active' => true, 'queue_prefix' => 'QA1']);
    $partialResponse = $this->actingAs($this->frontOffice)->get(route('visits.create', [
        'visit_date' => '2026-10-14',
        'service_id' => $service->id,
    ]));
    $partialResponse->assertOk();
    $partialResponse->assertInertia(fn (Assert $page) => $page
        ->component('visits/create')
        ->has('staff')
        ->has('services')
        ->where('visitDate', '2026-10-14')
        ->where('serviceId', $service->id)
    );
});

test('get visits show without staff and without team returns 200', function () {
    expect(Model::preventsLazyLoading())->toBeTrue();

    $service = Service::factory()->create(['is_active' => true, 'queue_prefix' => 'QA2']);

    $unassignedVisit = Visit::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $service->id,
        'team_id' => null,
        'staff_id' => null,
        'assigned_at' => null,
        'assigned_by' => null,
        'visit_status' => 'Created',
    ]);

    // As Admin
    $adminResponse = $this->actingAs($this->admin)->get(route('visits.show', $unassignedVisit));
    $adminResponse->assertOk();
    $adminResponse->assertInertia(fn (Assert $page) => $page
        ->component('visits/show')
        ->where('visit.id', $unassignedVisit->id)
    );

    // As Front Office
    $foResponse = $this->actingAs($this->frontOffice)->get(route('visits.show', $unassignedVisit));
    $foResponse->assertOk();
    $foResponse->assertInertia(fn (Assert $page) => $page
        ->component('visits/show')
        ->where('visit.id', $unassignedVisit->id)
    );
});

test('get appointments show with null scheduled_at returns 200 without TypeError', function () {
    expect(Model::preventsLazyLoading())->toBeTrue();

    $service = Service::factory()->create(['is_active' => true, 'queue_prefix' => 'QA3']);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $service->id,
        'team_id' => null,
        'staff_id' => null,
        'scheduled_at' => now(),
        'original_scheduled_at' => null,
        'status' => 'Pending',
    ]);

    Route::bind('appointment', function ($id) use ($appointment) {
        $appointment->scheduled_at = null;

        return $appointment;
    });

    // As Admin
    $adminResponse = $this->actingAs($this->admin)->get(route('appointments.show', $appointment));
    $adminResponse->assertOk();
    $adminResponse->assertInertia(fn (Assert $page) => $page
        ->component('appointments/show')
        ->where('appointment.id', $appointment->id)
    );

    // As Front Office
    $foResponse = $this->actingAs($this->frontOffice)->get(route('appointments.show', $appointment));
    $foResponse->assertOk();
    $foResponse->assertInertia(fn (Assert $page) => $page
        ->component('appointments/show')
        ->where('appointment.id', $appointment->id)
    );

    // As Registered Visitor
    $visitorResponse = $this->actingAs($this->visitor->user)->get(route('appointments.show', $appointment));
    $visitorResponse->assertOk();
    $visitorResponse->assertInertia(fn (Assert $page) => $page
        ->component('appointments/visitor/show')
        ->where('appointment.id', $appointment->id)
    );
});

test('appointment hasChangedSchedule returns false when scheduled_at or original_scheduled_at is null', function () {
    $appointment = new Appointment;

    $appointment->scheduled_at = null;
    $appointment->original_scheduled_at = now();
    expect($appointment->hasChangedSchedule())->toBeFalse();

    $appointment->scheduled_at = now();
    $appointment->original_scheduled_at = null;
    expect($appointment->hasChangedSchedule())->toBeFalse();

    $appointment->scheduled_at = null;
    $appointment->original_scheduled_at = null;
    expect($appointment->hasChangedSchedule())->toBeFalse();
});
