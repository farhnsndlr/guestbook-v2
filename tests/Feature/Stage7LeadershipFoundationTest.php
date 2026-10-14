<?php

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Models\Appointment;
use App\Models\LeadershipCorrespondence;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\LeadershipCorrespondenceService;
use App\Services\LeadershipServiceAvailabilityService;
use Database\Seeders\LeadershipServiceSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class, RolePermissionSeeder::class, LeadershipServiceSeeder::class]);
});

test('stage seven seeders are idempotent and grant decisions only to leadership secretary', function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(LeadershipServiceSeeder::class);

    $service = Service::where('code', 'KORESPONDENSI-PIMPINAN')->sole();
    $decisionPermissions = [
        PermissionName::LeadershipCorrespondenceVerify,
        PermissionName::LeadershipCorrespondenceApprove,
        PermissionName::LeadershipCorrespondenceReject,
        PermissionName::LeadershipCorrespondenceForward,
        PermissionName::LeadershipCorrespondenceComplete,
    ];

    expect(Service::where('code', 'KORESPONDENSI-PIMPINAN')->count())->toBe(1)
        ->and($service->workflow_type)->toBe(ServiceWorkflowType::LeadershipCorrespondence)
        ->and(Role::where('name', RoleName::LEADERSHIP_SECRETARY->value)->count())->toBe(1);

    $frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE);
    $administrator = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    foreach ($decisionPermissions as $permission) {
        expect($frontOffice->can($permission->value))->toBeFalse()
            ->and($administrator->can($permission->value))->toBeFalse();
    }

    $secretary = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY);
    foreach ($decisionPermissions as $permission) {
        expect($secretary->can($permission->value))->toBeTrue();
    }
});

test('stage seven correspondence stores exact workflow type for visits and appointments', function () {
    $service = Service::where('code', 'KORESPONDENSI-PIMPINAN')->sole();
    $visit = Visit::factory()->for($service)->create();
    $appointment = Appointment::factory()->for($service)->create();

    expect($visit->leadershipCorrespondence)->not->toBeNull()
        ->and($visit->service->workflow_type)->toBe(ServiceWorkflowType::LeadershipCorrespondence)
        ->and($appointment->leadershipCorrespondence)->not->toBeNull()
        ->and($appointment->service->workflow_type)->toBe(ServiceWorkflowType::LeadershipCorrespondence);
});

test('stage seven public service appears in both forms and creates corresponding records', function () {
    $service = Service::where('code', 'KORESPONDENSI-PIMPINAN')->sole();

    $availabilityService = app(LeadershipServiceAvailabilityService::class);
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $availabilityService->open($admin, now('Asia/Jakarta')->toDateString());

    presentServiceTeam($service);
    $this->get(route('guestbook.create'))->assertOk()->assertInertia(fn ($page) => $page
        ->where('services', fn ($services) => collect($services)->contains('id', $service->id)));

    $visitorUser = User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::REGISTERED_VISITOR);
    $visitor = Visitor::factory()->create(['user_id' => $visitorUser->id, 'email' => $visitorUser->email]);
    $this->actingAs($visitorUser)->get(route('appointments.visitor.create'))->assertOk()->assertInertia(fn ($page) => $page
        ->where('services', fn ($services) => collect($services)->contains('id', $service->id)));

    $visit = Visit::factory()->for($visitor)->for($service)->create();
    $appointment = Appointment::factory()->for($visitor)->for($service)->create();
    expect($visit->leadershipCorrespondence?->visit_id)->toBe($visit->id)
        ->and($appointment->leadershipCorrespondence?->appointment_id)->toBe($appointment->id);
});

test('stage seven creation service is idempotent and ordinary services create nothing', function () {
    $leadership = Service::where('code', 'KORESPONDENSI-PIMPINAN')->sole();
    $visit = Visit::factory()->for($leadership)->create();
    $correspondence = $visit->leadershipCorrespondence;

    app(LeadershipCorrespondenceService::class)->createFor($visit);
    app(LeadershipCorrespondenceService::class)->createFor($visit);

    expect(LeadershipCorrespondence::where('visit_id', $visit->id)->count())->toBe(1)
        ->and($correspondence->logs()->where('event', 'submitted')->count())->toBe(1);

    $ordinaryVisit = Visit::factory()->for(Service::factory()->create(['workflow_type' => ServiceWorkflowType::General]))->create();
    expect($ordinaryVisit->leadershipCorrespondence)->toBeNull();
});

test('stage seven administrator gate bypass does not expose secretary correspondence decisions', function () {
    $service = Service::where('code', 'KORESPONDENSI-PIMPINAN')->sole();
    $correspondence = Visit::factory()->for($service)->create()->leadershipCorrespondence;
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE);

    expect(Gate::forUser($admin)->allows('transition', $correspondence))->toBeFalse()
        ->and(Gate::forUser($frontOffice)->allows('transition', $correspondence))->toBeFalse();
});
