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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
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

    // SQLite allows PRAGMA foreign_keys change outside of active transaction
    DB::commit();
    DB::statement('PRAGMA foreign_keys = OFF');
    DB::table('appointments')->where('id', $appointment->id)->update([
        'team_id' => (string) Str::uuid(),
        'staff_id' => (string) Str::uuid(),
        'assigned_at' => now(),
    ]);
    DB::statement('PRAGMA foreign_keys = ON');
    DB::beginTransaction();

    $response = $this->actingAs($this->admin)->get(route('appointments.show', $appointment));

    expect($response->status())->not->toBe(500);
    $response->assertOk();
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

    $visit = Visit::factory()->for($service)->create([
        'visit_status' => 'Created',
    ]);

    $correspondence = $visit->leadershipCorrespondence;
    expect($correspondence)->not->toBeNull();

    $workflow = app(LeadershipCorrespondenceService::class);
    $workflow->verify($correspondence, $secretary);
    $workflow->verify($correspondence->fresh(), $secretary);
    $workflow->approve($correspondence, $secretary);
    $workflow->forwardToLeadership($correspondence, $secretary);
    $workflow->recordResponse($correspondence, $secretary, 'Tanggapan publik', 'Tanggapan internal');
    $workflow->complete($correspondence, $secretary);

    $freshCorrespondence = $correspondence->fresh();
    $freshVisit = $visit->fresh();

    // Assert status correspondence is Completed while visit status remains Created
    expect($freshCorrespondence->status)->toBe(LeadershipCorrespondenceStatus::Completed)
        ->and($freshVisit->visit_status)->toBe('Created');

    // UI show renders correspondence completed and visit status independently
    $response = $this->actingAs($secretary)->get("/leadership-correspondences/{$correspondence->id}");
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('leadership-correspondences/show')
        ->where('correspondence.status', 'Completed')
        ->where('correspondence.visit.visit_status', 'Created')
    );
});
