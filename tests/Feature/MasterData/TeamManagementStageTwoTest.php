<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use App\Services\TeamManagementService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

test('administrator can create team with members leader and services atomically', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $staff = Staff::factory()->count(2)->create();
    $service = Service::factory()->create();

    $response = $this->actingAs($admin)->post(route('teams.store'), [
        'code' => 'T-ATOMIC',
        'name' => 'Tim Atomik',
        'description' => 'Deskripsi atomik',
        'is_active' => true,
        'staff_ids' => [$staff[0]->id, $staff[1]->id],
        'leader_staff_id' => $staff[1]->id,
        'service_ids' => [$service->id],
    ]);

    $response->assertRedirect(route('teams.index'));

    $team = Team::query()->where('code', 'T-ATOMIC')->sole();
    expect($team->activeStaff()->count())->toBe(2)
        ->and($team->leader()->sole()->id)->toBe($staff[1]->id)
        ->and($team->activeServices()->sole()->id)->toBe($service->id);
});

test('update synchronizes inactive state on detached members and services without duplication', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $staffA = Staff::factory()->create();
    $staffB = Staff::factory()->create();
    $serviceA = Service::factory()->create();
    $serviceB = Service::factory()->create();

    $team = app(TeamManagementService::class)->create([
        'code' => 'T-SYNC',
        'name' => 'Tim Sinkron',
        'description' => 'Deskripsi',
        'is_active' => true,
        'staff_ids' => [$staffA->id],
        'leader_staff_id' => $staffA->id,
        'service_ids' => [$serviceA->id],
    ]);

    $response = $this->actingAs($admin)->put(route('teams.update', $team), [
        'code' => 'T-SYNC',
        'name' => 'Tim Sinkron Update',
        'description' => 'Deskripsi update',
        'is_active' => true,
        'staff_ids' => [$staffB->id],
        'leader_staff_id' => $staffB->id,
        'service_ids' => [$serviceB->id],
    ]);

    $response->assertRedirect(route('teams.index'));

    expect($team->activeStaff()->sole()->id)->toBe($staffB->id)
        ->and($team->memberships()->where('staff_id', $staffA->id)->sole()->is_active)->toBeFalse()
        ->and($team->activeServices()->sole()->id)->toBe($serviceB->id)
        ->and(TeamMembership::where('team_id', $team->id)->count())->toBe(2);

    $this->actingAs($admin)->put(route('teams.update', $team), [
        'code' => 'T-SYNC',
        'name' => 'Tim Sinkron Reactivate',
        'description' => 'Deskripsi reactivate',
        'is_active' => true,
        'staff_ids' => [$staffA->id, $staffB->id],
        'leader_staff_id' => $staffA->id,
        'service_ids' => [$serviceA->id, $serviceB->id],
    ]);

    expect(TeamMembership::where('team_id', $team->id)->count())->toBe(2)
        ->and($team->activeStaff()->count())->toBe(2)
        ->and($team->activeServices()->count())->toBe(2)
        ->and($team->leader()->sole()->id)->toBe($staffA->id);
});

test('staff only sees scoped teams and cannot access other teams detail', function () {
    $staffUser = User::factory()->create();
    $staffUser->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create(['user_id' => $staffUser->id]);

    $myTeam = app(TeamManagementService::class)->create([
        'code' => 'T-MY',
        'name' => 'Tim Milik Saya',
        'is_active' => true,
        'staff_ids' => [$staff->id],
        'leader_staff_id' => $staff->id,
        'service_ids' => [],
    ]);

    $otherTeam = Team::factory()->create(['name' => 'Tim Orang Lain', 'code' => 'T-OTHER']);

    $this->actingAs($staffUser)->get(route('teams.index'))->assertOk()->assertSee('Tim Milik Saya')->assertDontSee('Tim Orang Lain');
    $this->actingAs($staffUser)->get(route('teams.show', $myTeam))->assertOk();
    $this->actingAs($staffUser)->get(route('teams.show', $otherTeam))->assertForbidden();
});

test('legacy leader backfill migration handles all branches idempotently', function () {
    $userWithStaff = User::factory()->create();
    $staff = Staff::factory()->create(['user_id' => $userWithStaff->id]);

    $userWithoutStaff = User::factory()->create();

    $teamWithStaff = Team::factory()->create(['leader_staff_id' => $userWithStaff->id]);
    $teamWithoutStaff = Team::factory()->create(['leader_staff_id' => $userWithoutStaff->id]);
    $teamWithNull = Team::factory()->create(['leader_staff_id' => null]);

    /** @var Migration $migration */
    $migration = require database_path('migrations/2026_09_30_071526_create_team_memberships_table.php');

    $migration->down();
    $migration->up();
    $migration->down();
    $migration->up();

    expect(TeamMembership::query()->where('team_id', $teamWithStaff->id)->where('staff_id', $staff->id)->sole()->is_leader)->toBeTrue()
        ->and(TeamMembership::query()->where('team_id', $teamWithoutStaff->id)->count())->toBe(0)
        ->and(TeamMembership::query()->where('team_id', $teamWithNull->id)->count())->toBe(0);
});

test('seeder is idempotent and maintains valid rbac mapping', function () {
    (new RolePermissionSeeder)->run();
    (new RolePermissionSeeder)->run();

    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    $staff = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $visitor = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);

    expect($admin->can('create', Team::class))->toBeTrue()
        ->and($frontOffice->can('viewAny', Team::class))->toBeTrue()
        ->and($frontOffice->can('create', Team::class))->toBeFalse()
        ->and($staff->can('viewAny', Team::class))->toBeTrue()
        ->and($staff->can('create', Team::class))->toBeFalse()
        ->and($visitor->can('viewAny', Team::class))->toBeFalse();
});

test('public and visitor channels never leak team and membership data', function () {
    $secretStaff = Staff::factory()->create(['name' => 'Pegawai Rahasia Tahap Dua']);
    $service = Service::factory()->create(['name' => 'Layanan Publik Terbuka']);

    $secretTeam = app(TeamManagementService::class)->create([
        'code' => 'TEAM-RAHASIA-STAGE-2',
        'name' => 'Tim Rahasia Tahap Dua',
        'description' => 'Deskripsi rahasia tim tahap dua',
        'is_active' => true,
        'staff_ids' => [$secretStaff->id],
        'leader_staff_id' => $secretStaff->id,
        'service_ids' => [$service->id],
    ]);

    $visitorUser = User::factory()->create();
    $visitorUser->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $visitorUser->id, 'email' => $visitorUser->email]);

    $responses = [
        $this->get(route('guestbook.create')),
        $this->actingAs($visitorUser)->get(route('appointments.visitor.create')),
        $this->actingAs($visitorUser)->get(route('dashboard')),
        $this->actingAs($visitorUser)->get(route('history.index')),
        $this->actingAs($visitorUser)->get(route('visitor.feedback.index')),
    ];

    foreach ($responses as $response) {
        $content = $response->getContent();
        expect($content)->not->toContain('TEAM-RAHASIA-STAGE-2')
            ->and($content)->not->toContain('Tim Rahasia Tahap Dua')
            ->and($content)->not->toContain($secretTeam->id)
            ->and($content)->not->toContain('team_memberships');
    }
});
