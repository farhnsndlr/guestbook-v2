<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\Visitor;
use App\Services\MeetingMilestoneService;
use App\Services\RbacService;
use App\Services\TeamManagementService;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

afterEach(function () {
    Carbon::setTestNow();
});

function earlyStartFixture(string $status = 'Approved'): array
{
    $service = Service::factory()->create(['is_active' => true]);
    $team = Team::factory()->create(['is_active' => true]);
    $team->services()->attach($service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    TeamMembership::factory()->create(['team_id' => $team->id, 'staff_id' => $staff->id, 'is_active' => true]);
    $staff->services()->attach($service);
    $user = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $staff->update(['user_id' => $user->id]);
    $appointment = Appointment::factory()->create([
        'visitor_id' => Visitor::factory(),
        'team_id' => $team->id,
        'staff_id' => $staff->id,
        'assigned_by' => $user->id,
        'assigned_at' => now(),
        'service_id' => $service->id,
        'scheduled_at' => now()->addMinutes(15),
        'status' => $status,
    ]);

    return [$appointment, $staff, $user, $team];
}

test('appointment starts before at or after schedule using server time without changing schedule', function (int $offset) {
    Carbon::setTestNow('2026-09-10 06:10:00');
    [$appointment, , $user] = earlyStartFixture();
    $scheduledAt = now()->addMinutes($offset);
    $appointment->update(['scheduled_at' => $scheduledAt]);

    $this->actingAs($user)->post(route('appointments.start', $appointment))->assertSessionHas('success');

    $appointment->refresh();
    expect($appointment->scheduled_at->equalTo($scheduledAt))->toBeTrue()
        ->and($appointment->started_at->equalTo(now()))->toBeTrue()
        ->and($appointment->status)->toBe('In Progress')
        ->and($appointment->logs)->toHaveCount(1)
        ->and($appointment->logs->first()->scheduled_at->equalTo($scheduledAt))->toBeTrue()
        ->and($appointment->logs->first()->started_at->equalTo(now()))->toBeTrue()
        ->and($appointment->logs->first()->actor_id)->toBe($user->id);
})->with([15, 0, -15]);

test('appointment timeline exposes only primary milestones while audit remains available', function () {
    [$appointment, , $user] = earlyStartFixture();

    $this->actingAs($user)->post(route('appointments.start', $appointment));
    $this->actingAs($user)->post(route('appointments.complete', $appointment));
    $appointment->refresh()->load('logs.actor');

    $milestones = app(MeetingMilestoneService::class)->forAppointment($appointment);

    expect($appointment->logs)->toHaveCount(2)
        ->and($milestones->pluck('new_status')->all())->toBe(['Created', 'Meeting Started', 'Completed'])
        ->and($appointment->started_at)->not->toBeNull()
        ->and($appointment->completed_at)->not->toBeNull();
});

test('repeated start preserves first timestamp and creates one log', function () {
    [$appointment, , $user] = earlyStartFixture();

    $this->actingAs($user)->post(route('appointments.start', $appointment));
    $startedAt = $appointment->fresh()->started_at;
    $this->actingAs($user)->post(route('appointments.start', $appointment))->assertSessionHas('error');

    expect($appointment->fresh()->started_at->equalTo($startedAt))->toBeTrue()
        ->and($appointment->logs()->count())->toBe(1);
});

test('invalid lifecycle statuses cannot start', function (string $status) {
    [$appointment, , $user] = earlyStartFixture($status);

    $this->actingAs($user)->post(route('appointments.start', $appointment))->assertSessionHas('error');

    expect($appointment->fresh()->started_at)->toBeNull();
})->with(['Pending', 'Rejected', 'Cancelled', 'Completed']);

test('inactive or unrelated staff target cannot start', function (bool $inactive) {
    [$appointment, $staff, $user, $team] = earlyStartFixture();

    if ($inactive) {
        $staff->update(['is_active' => false]);
    } else {
        app(TeamManagementService::class)->deactivateMember($team, $staff);
        $staff->services()->detach($appointment->service_id);
    }

    $this->actingAs($user)->post(route('appointments.start', $appointment))->assertSessionHas('error');
    expect($appointment->fresh()->started_at)->toBeNull();
})->with([true, false]);

test('unassigned staff cannot start appointment', function () {
    [$appointment] = earlyStartFixture();
    $otherStaff = Staff::factory()->create(['is_active' => true]);
    $other = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $otherStaff->update(['user_id' => $other->id]);

    $this->actingAs($other)->post(route('appointments.start', $appointment))->assertForbidden();
});

test('detail and history expose scheduled actual start and completion separately', function () {
    [$appointment, , $user] = earlyStartFixture();
    $appointment->update([
        'status' => 'Completed',
        'started_at' => now()->subMinutes(30),
        'completed_at' => now()->subMinutes(10),
    ]);

    $this->actingAs($user)->get(route('appointments.show', $appointment))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('appointment.scheduled_at', $appointment->fresh()->scheduled_at->toISOString())
            ->where('appointment.started_at', $appointment->fresh()->started_at->toISOString())
            ->where('appointment.completed_at', $appointment->fresh()->completed_at->toISOString()));

    $this->actingAs($user)->get(route('history.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('history.data.0.scheduled_at', $appointment->fresh()->scheduled_at->format('Y-m-d H:i:s'))
            ->where('history.data.0.started_at', $appointment->fresh()->started_at->format('Y-m-d H:i:s'))
            ->where('history.data.0.completed_at', $appointment->fresh()->completed_at->format('Y-m-d H:i:s')));
});
