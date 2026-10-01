<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\StaffAttendance;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Services\RbacService;
use App\Services\TeamAttendanceService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
    $this->travelTo(now()->parse('2026-09-04 18:00:00 UTC'));
});

function attendanceUser(RoleName $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

test('administrator and front office can record team attendance', function (RoleName $role) {
    $user = attendanceUser($role);
    $team = Team::factory()->create(['is_active' => true]);
    $this->actingAs($user)->post(route('team-attendances.store'), [
        'team_id' => $team->id, 'attendance_date' => '2026-09-05', 'status' => 'present',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $attendance = TeamAttendance::sole();
    expect($attendance->team_id)->toBe($team->id)
        ->and($attendance->recorded_by)->toBe($user->id)
        ->and($attendance->updated_by)->toBeNull()
        ->and($attendance->recorded_at)->not->toBeNull()
        ->and(StaffAttendance::count())->toBe(0);
})->with([RoleName::ADMINISTRATOR, RoleName::FRONT_OFFICE]);

test('staff and visitor cannot record or update team attendance', function (RoleName $role) {
    $attendance = TeamAttendance::factory()->create();
    $this->actingAs(attendanceUser($role))->post(route('team-attendances.store'), [
        'team_id' => $attendance->team_id, 'attendance_date' => '2026-09-05', 'status' => 'present',
    ])->assertForbidden();
    $this->patch(route('team-attendances.update', $attendance), ['status' => 'absent'])->assertForbidden();
    expect($attendance->fresh()->status)->toBe('present');
})->with([RoleName::STAFF, RoleName::REGISTERED_VISITOR]);

test('staff self check in is removed and cannot create personal or team attendance', function () {
    $this->actingAs(attendanceUser(RoleName::STAFF));
    foreach (range(1, 2) as $attempt) {
        $this->post('/staff-attendances/self-check-in', ['attendance_date' => '2020-01-01'])->assertNotFound();
    }
    expect(Route::has('staff-attendances.self-check-in'))->toBeFalse()
        ->and(StaffAttendance::count())->toBe(0)->and(TeamAttendance::count())->toBe(0);
});

test('non staff and unlinked staff cannot use removed self check in', function () {
    foreach ([RoleName::REGISTERED_VISITOR, RoleName::STAFF] as $role) {
        $this->actingAs(attendanceUser($role))->post('/staff-attendances/self-check-in')->assertNotFound();
    }
    expect(StaffAttendance::count())->toBe(0);
});

test('status correction preserves original recorder and timestamp', function () {
    $recorder = attendanceUser(RoleName::FRONT_OFFICE);
    $updater = attendanceUser(RoleName::ADMINISTRATOR);
    $attendance = app(TeamAttendanceService::class)->recordAttendance(Team::factory()->create(), '2026-09-05', 'present', $recorder);
    $recordedAt = $attendance->recorded_at;
    $this->travel(1)->hours();
    $this->actingAs($updater)->patch(route('team-attendances.update', $attendance), ['status' => 'absent'])->assertRedirect()->assertSessionHasNoErrors();
    expect($attendance->refresh()->status)->toBe('absent')
        ->and($attendance->recorded_by)->toBe($recorder->id)
        ->and($attendance->recorded_at->equalTo($recordedAt))->toBeTrue()
        ->and($attendance->updated_by)->toBe($updater->id);
});

test('same status update leaves audit fields unchanged', function () {
    $user = attendanceUser(RoleName::FRONT_OFFICE);
    $attendance = TeamAttendance::factory()->create(['attendance_date' => '2026-09-05', 'recorded_by' => $user->id]);
    $original = $attendance->fresh()->getAttributes();
    $this->travel(1)->hours();
    app(TeamAttendanceService::class)->updateAttendanceStatus($attendance, 'present', $user);
    expect($attendance->fresh()->getAttributes())->toBe($original);
});

test('date query includes active unrecorded teams without creating attendance', function () {
    $recorded = Team::factory()->create(['is_active' => true]);
    $unrecorded = Team::factory()->create(['is_active' => true]);
    Team::factory()->create(['is_active' => false]);
    TeamAttendance::factory()->create(['team_id' => $recorded, 'attendance_date' => '2026-09-05']);
    $rows = app(TeamAttendanceService::class)->rows(['date' => '2026-09-05']);
    expect($rows)->toHaveCount(2)
        ->and($rows->firstWhere('id', $unrecorded->id)['attendance'])->toBeNull()
        ->and(TeamAttendance::count())->toBe(1);
});

test('recorded and unrecorded filters apply before team pagination', function () {
    $teams = Team::factory()->count(16)->create(['is_active' => true]);
    TeamAttendance::factory()->create(['team_id' => $teams->last(), 'attendance_date' => '2026-09-05', 'status' => 'absent']);
    $this->actingAs(attendanceUser(RoleName::ADMINISTRATOR))->get(route('team-attendances.index', ['date' => '2026-09-05', 'status' => 'absent']))
        ->assertInertia(fn (Assert $page) => $page->component('team-attendances/index', false)
            ->where('teams.total', 1)->where('teams.data.0.id', $teams->last()->id)->where('summary.absent_count', 1));
    $this->get(route('team-attendances.index', ['date' => '2026-09-05', 'status' => 'unrecorded']))
        ->assertInertia(fn (Assert $page) => $page->where('teams.total', 15)->has('teams.data', 15)->where('summary.unrecorded_count', 15));
});

test('removed service detail never redirects to supplied return_to', function () {
    $service = Service::factory()->create();
    $this->actingAs(attendanceUser(RoleName::ADMINISTRATOR));
    foreach (['/staff-attendances?date=2026-09-05&page=2', 'https://evil.com/phishing'] as $returnTo) {
        $this->get('/staff-attendances/services/'.$service->id.'?'.http_build_query(['return_to' => $returnTo]))->assertNotFound();
    }
    expect(Route::has('staff-attendances.services.show'))->toBeFalse();
});

test('administrator and front office can filter team attendance by active service', function (RoleName $role) {
    $service = Service::factory()->create(['is_active' => true]);
    $team = Team::factory()->create(['is_active' => true]);
    $team->services()->attach($service, ['id' => (string) Str::uuid(), 'is_active' => true]);
    Team::factory()->create(['is_active' => true]);
    TeamAttendance::factory()->create(['team_id' => $team, 'attendance_date' => '2026-09-05']);
    $this->actingAs(attendanceUser($role))->get(route('team-attendances.index', ['date' => '2026-09-05', 'service_id' => $service->id]))
        ->assertInertia(fn (Assert $page) => $page->component('team-attendances/index', false)
            ->where('teams.total', 1)->where('teams.data.0.id', $team->id)->where('teams.data.0.attendance.status', 'present'));
})->with([RoleName::ADMINISTRATOR, RoleName::FRONT_OFFICE]);

test('staff cannot open team attendance or removed service detail', function () {
    $this->actingAs(attendanceUser(RoleName::STAFF))->get(route('team-attendances.index'))->assertForbidden();
    $this->get('/staff-attendances/services/'.Service::factory()->create()->id)->assertNotFound();
});

test('duplicate recording is idempotent while database rejects duplicate team date', function () {
    $user = attendanceUser(RoleName::ADMINISTRATOR);
    $attendance = TeamAttendance::factory()->create(['attendance_date' => '2026-09-05', 'recorded_by' => $user]);
    $this->actingAs($user)->post(route('team-attendances.store'), [
        'team_id' => $attendance->team_id, 'attendance_date' => '2026-09-05', 'status' => 'present',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect(TeamAttendance::count())->toBe(1);
    expect(fn () => TeamAttendance::factory()->create([
        'team_id' => $attendance->team_id, 'attendance_date' => '2026-09-05',
    ]))->toThrow(QueryException::class);
});
