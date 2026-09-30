<?php

use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Services\TeamManagementService;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => $this->service = app(TeamManagementService::class));

test('staff can actively belong to multiple teams', function () {
    $staff = Staff::factory()->create();
    $teams = Team::factory()->count(2)->create();

    $teams->each(fn (Team $team) => $this->service->addMember($team, $staff));

    expect($staff->activeTeams()->count())->toBe(2);
});

test('membership is unique and reuses inactive record', function () {
    $team = Team::factory()->create();
    $staff = Staff::factory()->create();
    $membership = $this->service->addMember($team, $staff);
    $this->service->deactivateMember($team, $staff);
    $reactivated = $this->service->addMember($team, $staff);

    expect($reactivated->id)->toBe($membership->id)
        ->and($reactivated->is_active)->toBeTrue()
        ->and($reactivated->left_at)->toBeNull();

    TeamMembership::factory()->create(['team_id' => $team->id, 'staff_id' => $staff->id]);
})->throws(QueryException::class);

test('inactive team and staff reject active membership', function () {
    $this->service->addMember(Team::factory()->inactive()->create(), Staff::factory()->create());
})->throws(ValidationException::class);

test('leader must be active member and replacement is atomic', function () {
    $team = Team::factory()->create();
    $first = Staff::factory()->create();
    $second = Staff::factory()->create();
    $this->service->addMember($team, $first);
    $this->service->addMember($team, $second);
    $this->service->setLeader($team, $first);
    $this->service->setLeader($team, $second);

    expect($team->leader()->sole()->id)->toBe($second->id)
        ->and($team->memberships()->where('staff_id', $first->id)->sole()->is_active)->toBeTrue()
        ->and($team->memberships()->where('is_leader', true)->count())->toBe(1);
});

test('non-member cannot become leader', function () {
    $this->service->setLeader(Team::factory()->create(), Staff::factory()->create());
})->throws(ValidationException::class);

test('team and service have many-to-many active mappings with reactivation', function () {
    $team = Team::factory()->create();
    $services = Service::factory()->count(2)->create();
    $this->service->mapService($team, $services[0]);
    $this->service->mapService($team, $services[1]);
    $this->service->deactivateService($team, $services[0]);
    $this->service->mapService($team, $services[0]);

    expect($team->activeServices()->count())->toBe(2)
        ->and($services[0]->activeTeams()->sole()->id)->toBe($team->id);
});

test('inactive service rejects active mapping', function () {
    $this->service->mapService(Team::factory()->create(), Service::factory()->inactive()->create());
})->throws(ValidationException::class);
