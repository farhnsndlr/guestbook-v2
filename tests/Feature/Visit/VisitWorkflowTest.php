<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\MeetingMilestoneService;
use App\Services\RbacService;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

function wfSetup(string $status = 'Created'): array
{
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => $status,
    ]);

    return [$visit];
}

$wfActions = ['verify' => 'Created', 'check-in' => 'Verified', 'waiting' => 'Checked-in', 'start-service' => 'Waiting', 'complete' => 'In Service'];

foreach ($wfActions as $action => $requiredStatus) {
    test("{$action} from {$requiredStatus} works", function () use ($action, $requiredStatus) {
        $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
        [$visit] = wfSetup($requiredStatus);

        $response = $this->actingAs($admin)->post(route("visits.{$action}", $visit));
        $response->assertRedirect();
        $response->assertSessionHas('success');

        // Log entry was created
        $visit->refresh();
        expect($visit->logs)->toHaveCount(1);
        expect($visit->logs->first()->new_status)->toBe($visit->visit_status);
    });
}

test('check in sets arrived_at timestamp', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visit] = wfSetup('Verified');

    $this->actingAs($admin)->post(route('visits.check-in', $visit));
    $visit->refresh();
    expect($visit->visit_status)->toBe('Checked-in');
    expect($visit->arrived_at)->not->toBeNull();
});

test('start and complete retain operational timestamps', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visit] = wfSetup('Waiting');

    $this->actingAs($admin)->post(route('visits.start-service', $visit));
    $visit->refresh();
    expect($visit->visit_status)->toBe('In Service')
        ->and($visit->started_at)->not->toBeNull();

    $this->actingAs($admin)->post(route('visits.complete', $visit));
    $visit->refresh();
    expect($visit->visit_status)->toBe('Completed')
        ->and($visit->completed_at)->not->toBeNull();
});

test('user timeline contains only primary visit milestones while audit remains granular', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visit] = wfSetup('Created');

    foreach (['verify', 'check-in', 'waiting', 'start-service', 'complete'] as $action) {
        $this->actingAs($admin)->post(route("visits.{$action}", $visit));
        $visit->refresh();
    }

    $visit->load('logs.actor');
    $milestones = app(MeetingMilestoneService::class)->forVisit($visit);

    expect($visit->logs)->toHaveCount(5)
        ->and($milestones->pluck('new_status')->all())->toBe(['Created', 'Verified', 'Meeting Started', 'Completed'])
        ->and($milestones->pluck('new_status'))->not->toContain('Checked-in', 'Waiting', 'In Service');
});

$invalidTransitions = [
    'Created' => ['check-in', 'waiting', 'start-service', 'complete'],
    'Verified' => ['verify', 'waiting', 'start-service', 'complete'],
    'Checked-in' => ['verify', 'check-in', 'start-service', 'complete'],
    'Waiting' => ['verify', 'check-in', 'waiting', 'complete'],
    'In Service' => ['verify', 'check-in', 'waiting', 'start-service'],
    'Completed' => ['verify', 'check-in', 'waiting', 'start-service', 'complete'],
];

foreach ($invalidTransitions as $status => $actions) {
    foreach ($actions as $action) {
        test("cannot {$action} from {$status}", function () use ($status, $action) {
            $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
            [$visit] = wfSetup($status);

            $response = $this->actingAs($admin)->post(route("visits.{$action}", $visit));
            $response->assertRedirect();
            $response->assertSessionHas('error');
            expect($visit->fresh()->visit_status)->toBe($status);
        });
    }
}

test('log records include actor', function () {
    $admin = User::factory()->create(['name' => 'Admin Actor'])->assignRole(RoleName::ADMINISTRATOR);
    [$visit] = wfSetup('Created');

    $this->actingAs($admin)->post(route('visits.verify', $visit));

    $log = $visit->fresh()->logs->first();
    expect((int) $log->actor_id)->toBe($admin->id);
    expect($log->actor_type)->toBe(User::class);
});

test('registered visitor cannot transition visits', function () {
    $rv = User::factory()->create();
    $rv->email_verified_at = now();
    $rv->save();
    $rv->assignRole(RoleName::REGISTERED_VISITOR);
    [$visit] = wfSetup('Created');

    $this->actingAs($rv)->post(route('visits.verify', $visit))->assertForbidden();
});
