<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Services\RbacService;
use App\Services\ServiceAvailabilityService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
    $this->travelTo(now()->parse('2026-10-01 18:00:00 UTC'));
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);
    $this->team = Team::factory()->create(['is_active' => true]);
});

test('recording is idempotent and corrections preserve original recorder and time', function () {
    $payload = ['team_id' => $this->team->id, 'attendance_date' => '2026-10-02', 'status' => 'present'];
    $this->actingAs($this->admin)->post(route('team-attendances.store'), $payload)->assertRedirect();
    $original = TeamAttendance::sole();
    $this->travel(2)->hours();
    $this->post(route('team-attendances.store'), $payload)->assertRedirect();
    expect(TeamAttendance::count())->toBe(1)
        ->and(TeamAttendance::sole()->updated_at->equalTo($original->updated_at))->toBeTrue();
    $this->patch(route('team-attendances.update', $original), ['status' => 'absent'])->assertRedirect();
    expect($original->refresh()->status)->toBe('absent')
        ->and($original->recorded_by)->toBe($this->admin->id)
        ->and($original->updated_by)->toBe($this->admin->id)
        ->and($original->recorded_at->equalTo($original->created_at))->toBeTrue();
});

test('front office writes Jakarta today only while administrator corrects history', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);
    $payload = ['team_id' => $this->team->id, 'attendance_date' => '2026-10-01', 'status' => 'present'];
    $this->actingAs($frontOffice)->post(route('team-attendances.store'), $payload)->assertForbidden();
    $this->post(route('team-attendances.store'), [...$payload, 'attendance_date' => '2026-10-03'])->assertForbidden();
    $this->post(route('team-attendances.store'), [...$payload, 'attendance_date' => '2026-10-02'])->assertRedirect();
    $history = TeamAttendance::factory()->create(['team_id' => $this->team, 'attendance_date' => '2026-09-01']);
    $this->patch(route('team-attendances.update', $history), ['status' => 'absent'])->assertForbidden();
    $this->actingAs($this->admin)->patch(route('team-attendances.update', $history), ['status' => 'absent'])->assertRedirect();
});

test('staff and visitors denied every attendance endpoint', function (RoleName $role) {
    $user = User::factory()->create();
    $user->assignRole($role->value);
    $attendance = TeamAttendance::factory()->create();
    $this->actingAs($user)->get(route('team-attendances.index'))->assertForbidden();
    $this->get(route('team-attendances.export'))->assertForbidden();
    $this->post(route('team-attendances.store'), [])->assertForbidden();
    $this->patch(route('team-attendances.update', $attendance), ['status' => 'absent'])->assertForbidden();
})->with([RoleName::STAFF, RoleName::REGISTERED_VISITOR]);

test('inactive teams and invalid status rejected', function () {
    $this->team->update(['is_active' => false]);
    $this->actingAs($this->admin)->post(route('team-attendances.store'), [
        'team_id' => $this->team->id, 'attendance_date' => '2026-10-02', 'status' => 'present',
    ])->assertSessionHasErrors('team_id');
    $this->team->update(['is_active' => true]);
    $this->post(route('team-attendances.store'), [
        'team_id' => $this->team->id, 'attendance_date' => '2026-10-02', 'status' => 'late',
    ])->assertSessionHasErrors('status');
});

test('availability requires active service team pivot and present Jakarta date', function () {
    $availability = app(ServiceAvailabilityService::class);
    $service = Service::factory()->create(['is_active' => true]);
    $this->team->services()->attach($service, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $attendance = TeamAttendance::factory()->create(['team_id' => $this->team, 'attendance_date' => '2026-10-02']);
    $visit = new Visit(['service_id' => $service->id, 'queue_date' => '2026-10-02', 'arrived_at' => '2026-10-01 18:00:00']);
    expect($availability->isTeamAvailableForVisit($this->team, $visit))->toBeTrue()
        ->and($availability->visitOperationalDate(new Visit(['arrived_at' => '2026-10-01 18:00:00 UTC'])))->toBe('2026-10-02')
        ->and($availability->isTeamPresent($this->team, '2026-10-01'))->toBeFalse()
        ->and($availability->operationalDate('2026-10-01T18:00:00Z'))->toBe('2026-10-02')
        ->and($availability->getAvailableTeams(null, $service->id)->modelKeys())->toBe([$this->team->id])
        ->and($availability->getAvailableServices()->modelKeys())->toBe([$service->id]);
    $attendance->update(['status' => 'absent']);
    expect($availability->isTeamAvailableForVisit($this->team, $visit))->toBeFalse();
    $attendance->update(['status' => 'present']);
    $this->team->services()->updateExistingPivot($service, ['is_active' => false]);
    expect($availability->isTeamAvailableForVisit($this->team, $visit))->toBeFalse();
    $this->team->services()->updateExistingPivot($service, ['is_active' => true]);
    $service->update(['is_active' => false]);
    expect($availability->isTeamAvailableForVisit($this->team, $visit))->toBeFalse();
    $service->update(['is_active' => true]);
    $this->team->update(['is_active' => false]);
    expect($availability->isTeamAvailableForVisit($this->team, $visit))->toBeFalse();
    $this->team->update(['is_active' => true]);
    $this->team->delete();
    expect($availability->isTeamAvailableForVisit($this->team, $visit))->toBeFalse()
        ->and($attendance->fresh()->team)->not->toBeNull();
});

test('shared locks are ordered and duplicate IDs collapse', function () {
    $other = Team::factory()->create();
    $ids = [$this->team->id, $other->id];
    sort($ids);
    DB::transaction(function () use ($ids) {
        expect(app(ServiceAvailabilityService::class)->lockTeams([$ids[1], $ids[0], $ids[1]])->modelKeys())->toBe($ids);
    });
});

test('index filters summary and workbook export agree', function () {
    TeamAttendance::factory()->create(['team_id' => $this->team, 'attendance_date' => '2026-10-02']);
    Team::factory()->create(['is_active' => true]);
    $this->actingAs($this->admin)->get(route('team-attendances.index', ['status' => 'present']))
        ->assertInertia(fn (Assert $page) => $page->component('team-attendances/index', false)
            ->has('teams.data', 1)->where('summary.present_count', 1)->where('summary.unrecorded_count', 0)
            ->where('filters.date', '2026-10-02')->where('canManage', true));
    $this->get(route('team-attendances.export'))->assertDownload('Kehadiran_Unit_2026-10-02.xlsx');
});

test('legacy routes removed without removing legacy history tables', function () {
    expect(Route::has('staff.attendance.index'))->toBeFalse()
        ->and(Route::has('staff-attendances.index'))->toBeFalse()
        ->and(Route::has('staff-attendances.self-check-in'))->toBeFalse()
        ->and(Schema::hasTable('staff_attendances'))->toBeTrue();
});

test('database enforces one record per team date', function () {
    TeamAttendance::factory()->create(['team_id' => $this->team]);
    TeamAttendance::factory()->create(['team_id' => $this->team]);
})->throws(QueryException::class);

test('history prevents hard deletion of team and actors', function (string $target) {
    $attendance = TeamAttendance::factory()->create(['team_id' => $this->team, 'recorded_by' => $this->admin]);
    match ($target) {
        'team' => $this->team->forceDelete(),
        'recorder' => $this->admin->delete(),
        'updater' => (function () use ($attendance) {
            $actor = User::factory()->create();
            $attendance->update(['updated_by' => $actor->id]);
            $actor->delete();
        })(),
    };
})->with(['team', 'recorder', 'updater'])->throws(QueryException::class);
