<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\AssignmentHistory;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\AppointmentService;
use App\Services\AppointmentWorkflowService;
use App\Services\MeetingAssignmentService;
use App\Services\VisitManagementService;
use App\Services\VisitWorkflowService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed();
    Notification::fake();
    Mail::fake();
    Http::preventStrayRequests();
    config(['inertia.ssr.enabled' => false]);
});

function assignmentUser(RoleName $role = RoleName::ADMINISTRATOR): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function eligibleTeam(Service $service, Staff ...$staff): Team
{
    $team = Team::factory()->create(['is_active' => true]);
    $team->services()->attach($service, ['id' => Str::uuid(), 'is_active' => true]);
    foreach ($staff as $member) {
        $team->staff()->attach($member, ['id' => Str::uuid(), 'is_active' => true, 'joined_at' => now()]);
        if (! $member->services()->whereKey($service->id)->exists()) {
            $member->services()->attach($service->id);
        }
    }

    TeamAttendance::factory()->create(['team_id' => $team, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => 'present']);

    return $team;
}

test('general edits preserve new assignments and reject staff changes', function (string $model, string $serviceClass) {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create();
    $team = eligibleTeam($service, $staff);
    $meeting = $model::factory()->create(['service_id' => $service, 'staff_id' => null]);
    $actor = assignmentUser();
    app(MeetingAssignmentService::class)->assign($meeting, $team, $staff, $actor);

    app($serviceClass)->update($meeting, ['staff_id' => $staff->id], $actor);
    expect($meeting->fresh()->staff_id)->toBe($staff->id);
    expect(fn () => app($serviceClass)->update($meeting, ['staff_id' => Staff::factory()->create()->id], $actor))
        ->toThrow(ValidationException::class);
    expect(AssignmentHistory::count())->toBe(1);
})->with([[Visit::class, VisitManagementService::class], [Appointment::class, AppointmentService::class]]);

test('general updates cannot change immutable assignments but allow unrelated edits', function (string $model, string $serviceClass, string $route, bool $assigned, string $state) {
    $actor = assignmentUser();
    $service = Service::factory()->create();
    $nextService = Service::factory()->create();
    $staff = Staff::factory()->create(['is_active' => true]);
    $replacement = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach([$service->id, $nextService->id]);
    $replacement->services()->attach($service);
    $meeting = $model::factory()->create([
        'service_id' => $service, 'staff_id' => $assigned ? null : $staff->id,
        'team_id' => null, 'assigned_at' => null, 'assigned_by' => null,
    ]);
    if ($assigned) {
        $team = eligibleTeam($service, $staff, $replacement);
        $team->services()->attach($nextService, ['id' => Str::uuid(), 'is_active' => true]);
        app(MeetingAssignmentService::class)->assign($meeting, $team, $staff, $actor);
    }

    $meeting->refresh();
    $model::whereKey($meeting->id)->update($state === 'started'
        ? ['started_at' => now()]
        : [$model === Visit::class ? 'visit_status' : 'status' => 'Completed']);
    $original = $meeting->fresh()->only(['staff_id', 'service_id', 'team_id', 'assigned_at', 'assigned_by']);
    $historyCount = AssignmentHistory::count();
    $field = $model === Visit::class ? 'notes' : 'description';
    $payload = [
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now('Asia/Jakarta')->next('Monday')->setTime(10, 0)->toIso8601String(),
        $field => 'Updated',
    ];
    $this->actingAs($actor);

    foreach ([['staff_id' => $replacement->id], ['staff_id' => null], ['service_id' => $nextService->id]] as $change) {
        expect(fn () => app($serviceClass)->update($meeting, $change, $actor))
            ->toThrow(InvalidArgumentException::class, 'Penugasan tidak dapat diubah');
        if ($change !== ['staff_id' => null] || $model === Visit::class) {
            $this->put(route($route, $meeting), array_replace($payload, $change))
                ->assertRedirect()->assertSessionHas('error', 'Penugasan tidak dapat diubah setelah pertemuan dimulai atau selesai.');
        }
        expect($meeting->fresh()->only(array_keys($original)))->toEqual($original)
            ->and($meeting->fresh()->getAttribute($field))->not->toBe('Updated')
            ->and(AssignmentHistory::count())->toBe($historyCount);
    }

    $staff->update(['is_active' => false]);
    app($serviceClass)->update($meeting, [$field => 'Service edit'], $actor);
    expect($meeting->fresh()->getAttribute($field))->toBe('Service edit');
    $this->put(route($route, $meeting), $payload)->assertRedirect()->assertSessionHas('success');
    expect($meeting->fresh()->getAttribute($field))->toBe('Updated')
        ->and($meeting->fresh()->only(array_keys($original)))->toEqual($original)
        ->and(AssignmentHistory::count())->toBe($historyCount);
})->with([
    'visit' => [Visit::class, VisitManagementService::class, 'visits.update'],
    'appointment' => [Appointment::class, AppointmentService::class, 'appointments.update'],
])->with(['legacy' => false, 'assigned' => true])->with(['started', 'completed']);

test('unassigned meetings cannot acquire staff through general edit', function (string $model, string $serviceClass) {
    $meeting = $model::factory()->create(['staff_id' => null]);
    expect(fn () => app($serviceClass)->update($meeting, ['staff_id' => Staff::factory()->create()->id], assignmentUser()))
        ->toThrow(ValidationException::class);
    expect($meeting->fresh()->staff_id)->toBeNull();
})->with([[Visit::class, VisitManagementService::class], [Appointment::class, AppointmentService::class]]);

test('service edits preserve compatible assignments otherwise unassign with history', function (string $model, string $serviceClass, bool $compatible) {
    $service = Service::factory()->create();
    $next = Service::factory()->create();
    $staff = Staff::factory()->create();
    $team = eligibleTeam($service, $staff);
    if ($compatible) {
        $team->services()->attach($next, ['id' => Str::uuid(), 'is_active' => true]);
    }
    $meeting = $model::factory()->create(['service_id' => $service, 'staff_id' => null]);
    $actor = assignmentUser();
    app(MeetingAssignmentService::class)->assign($meeting, $team, $staff, $actor);
    app($serviceClass)->update($meeting, ['service_id' => $next->id], $actor);
    expect($meeting->fresh()->service_id)->toBe($next->id)
        ->and($meeting->fresh()->staff_id)->toBe($compatible ? $staff->id : null)
        ->and(AssignmentHistory::count())->toBe($compatible ? 1 : 2);
    if (! $compatible) {
        expect(AssignmentHistory::where('action', 'unassigned')->sole()->reason)->toBe('Layanan diubah');
    }
})->with([[Visit::class, VisitManagementService::class], [Appointment::class, AppointmentService::class]])->with([true, false]);

test('visitor pending edit clears even compatible assignment without service change', function () {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create();
    $team = eligibleTeam($service, $staff);
    $appointment = Appointment::factory()->create(['service_id' => $service, 'staff_id' => null, 'status' => 'Pending']);
    app(MeetingAssignmentService::class)->assign($appointment, $team, $staff, assignmentUser());
    app(AppointmentService::class)->update($appointment, ['purpose' => 'Updated'], assignmentUser(RoleName::REGISTERED_VISITOR));
    expect($appointment->fresh())->staff_id->toBeNull()->team_id->toBeNull()->assigned_at->toBeNull();
    expect(AssignmentHistory::where('action', 'unassigned')->sole()->reason)->toBe('Layanan diubah');
});

test('approval reloads stale status and assignment before guarding', function (string $change) {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create();
    $staff->services()->attach($service);
    $appointment = Appointment::factory()->create(['service_id' => $service, 'staff_id' => $staff, 'status' => 'Pending']);
    Appointment::whereKey($appointment->id)->update($change === 'status' ? ['status' => 'Cancelled'] : ['staff_id' => null]);
    expect(fn () => app(AppointmentWorkflowService::class)->approve($appointment))->toThrow(InvalidArgumentException::class);
    expect($appointment->fresh()->status)->toBe($change === 'status' ? 'Cancelled' : 'Pending');
})->with(['status', 'assignment']);

test('legacy disposition cannot mutate new assignment', function () {
    $actor = assignmentUser(RoleName::STAFF);
    $staff = Staff::factory()->create(['user_id' => $actor->id]);
    $target = Staff::factory()->create();
    $service = Service::factory()->create();
    $staff->services()->attach($service);
    $target->services()->attach($service);
    $team = eligibleTeam($service, $staff);
    $appointment = Appointment::factory()->create(['service_id' => $service, 'staff_id' => null, 'status' => 'Pending']);
    app(MeetingAssignmentService::class)->assign($appointment, $team, $staff, assignmentUser());
    expect(fn () => app(AppointmentWorkflowService::class)->dispose($appointment->fresh(), $target, 'Bypass', $actor))
        ->toThrow(AuthorizationException::class);
    expect($appointment->fresh()->staff_id)->toBe($staff->id)->and(AssignmentHistory::count())->toBe(1);
    $this->actingAs($actor)->post(route('appointments.dispose', $appointment), ['target_staff_id' => $target->id])->assertForbidden();
});

test('legacy disposition is forbidden for every role without side effects', function (string $role) {
    $actor = assignmentUser(RoleName::from($role));
    $staff = Staff::factory()->create(['user_id' => $actor->id]);
    $target = Staff::factory()->create();
    $service = Service::factory()->create();
    eligibleTeam($service, $staff, $target);
    $appointment = Appointment::factory()->create(['service_id' => $service, 'staff_id' => $staff, 'status' => 'Pending']);
    $before = $appointment->fresh()->getAttributes();

    $this->actingAs($actor)->post(route('appointments.dispose', $appointment), ['target_staff_id' => $target->id])->assertForbidden();
    expect(fn () => app(AppointmentWorkflowService::class)->dispose($appointment, $target, 'Bypass', $actor))
        ->toThrow(AuthorizationException::class);
    expect($appointment->fresh()->getAttributes())->toBe($before)
        ->and($appointment->logs()->count())->toBe(0)
        ->and(AssignmentHistory::count())->toBe(0);
    Notification::assertNothingSent();
    Mail::assertNothingSent();
})->with(RoleName::values());

test('assignment domain failures return validation errors', function () {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create();
    $team = eligibleTeam($service, $staff);
    $visit = Visit::factory()->create(['service_id' => $service, 'staff_id' => null]);
    $team->staff()->detach($staff);
    $this->actingAs(assignmentUser())->putJson(route('visits.assignment.update', $visit), ['team_id' => $team->id, 'staff_id' => $staff->id])
        ->assertUnprocessable()->assertJsonValidationErrors('staff_id');
    $visit->update(['started_at' => now()]);
    $this->deleteJson(route('visits.assignment.destroy', $visit), ['reason' => 'Cancel'])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
});

test('internal detail capabilities use team eligibility and mutable status', function () {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create();
    $team = eligibleTeam($service, $staff);
    $appointment = Appointment::factory()->create(['service_id' => $service, 'staff_id' => null, 'status' => 'Approved']);
    $actor = assignmentUser();
    app(MeetingAssignmentService::class)->assign($appointment, $team, $staff, $actor);
    app(MeetingAssignmentService::class)->unassign($appointment->fresh(), $actor, 'Perubahan jadwal');
    $this->actingAs($actor)->get(route('appointments.show', $appointment))->assertOk()->assertInertia(fn ($page) => $page
        ->where('can.assign', true)
        ->has('assignmentHistories', 2)
        ->where('assignmentHistories.0.action', 'unassigned')
        ->where('assignmentHistories.0.reason', 'Perubahan jadwal')
        ->where('assignmentHistories.0.assigned_by.name', $actor->name)
        ->where('assignmentHistories.1.new_team.id', $team->id)
        ->where('assignmentHistories.1.new_staff.id', $staff->id));
    app(MeetingAssignmentService::class)->assign($appointment->fresh(), $team, $staff, $actor);
    $appointment->update(['status' => 'In Progress', 'started_at' => now()]);
    $this->get(route('appointments.show', $appointment))->assertInertia(fn ($page) => $page->where('can.assign', false));
    $visit = Visit::factory()->create(['staff_id' => null, 'visit_status' => 'Created']);
    $this->get(route('visits.show', $visit))->assertInertia(fn ($page) => $page->where('transitions.can_verify', false));
});

test('visitor visit detail excludes internal assignment and relations', function () {
    $actor = assignmentUser(RoleName::REGISTERED_VISITOR);
    $visitor = Visitor::factory()->create(['user_id' => $actor->id]);
    $visit = Visit::factory()->create(['visitor_id' => $visitor]);
    $this->actingAs($actor)->get(route('visits.show', $visit))->assertOk()->assertInertia(fn ($page) => $page
        ->missing('visit.staff')->missing('visit.staff_id')->missing('visit.team')->missing('visit.team_id')
        ->missing('visit.assigned_by')->missing('visit.assigned_at')->missing('visit.appointment')->missing('visit.logs')
        ->where('assignment', null)->where('milestones', []));
});

test('assignment permissions are model specific and separate from history', function () {
    $actor = assignmentUser(RoleName::FRONT_OFFICE);
    $role = Role::findByName(RoleName::FRONT_OFFICE->value);
    $role->syncPermissions(['visits.assign', 'visitors.view']);
    $actor->unsetRelation('roles');
    $visit = Visit::factory()->create();
    $appointment = Appointment::factory()->create();
    expect($actor->can('assign', $visit))->toBeTrue()
        ->and($actor->can('assign', $appointment))->toBeFalse()
        ->and($actor->can('viewAssignmentHistory', $visit))->toBeFalse();
    $role->givePermissionTo('assignment-history.view');
    $actor->unsetRelation('roles');
    expect($actor->can('viewAssignmentHistory', $visit))->toBeTrue();
});

test('assignment migration rolls back and reapplies with staff foreign keys intact', function () {
    $migration = require database_path('migrations/2026_10_01_015916_add_team_assignment_fields_and_create_assignment_histories.php');
    $migration->down();
    foreach (['visits', 'appointments'] as $table) {
        expect(Schema::hasColumn($table, 'team_id'))->toBeFalse();
        expect(collect(Schema::getForeignKeys($table))->contains(fn (array $key) => $key['columns'] === ['staff_id'] && $key['on_delete'] === 'cascade'))->toBeTrue();
    }
    $migration->up();
    expect(Schema::hasTable('assignment_histories'))->toBeTrue();
});

test('visit assignment uses active team mapping and membership with staff service', function () {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create(['is_active' => true]);
    $team = eligibleTeam($service, $staff);
    $visit = Visit::factory()->create(['service_id' => $service, 'staff_id' => null]);
    $actor = assignmentUser();

    app(MeetingAssignmentService::class)->assign($visit, $team, $staff, $actor);

    expect($visit->fresh())
        ->team_id->toBe($team->id)
        ->staff_id->toBe($staff->id)
        ->assigned_by->toBe($actor->id)
        ->assigned_at->not->toBeNull();
    expect(AssignmentHistory::sole())
        ->action->toBe('assigned')
        ->new_team_id->toBe($team->id)
        ->new_staff_id->toBe($staff->id);
});

test('assignment options return eligible teams then active member staff', function () {
    $service = Service::factory()->create();
    $eligible = Staff::factory()->create(['name' => 'Eligible', 'is_active' => true]);
    $inactive = Staff::factory()->create(['is_active' => false]);
    $team = eligibleTeam($service, $eligible, $inactive);
    $visit = Visit::factory()->create(['service_id' => $service]);

    $this->actingAs(assignmentUser(RoleName::FRONT_OFFICE))
        ->getJson(route('visits.assignment-options', $visit))
        ->assertOk()
        ->assertJsonPath('teams.0.id', $team->id)
        ->assertJsonPath('teams.0.code', $team->code)
        ->assertJsonPath('teams.0.name', $team->name)
        ->assertJsonPath('teams.0.staff.0.id', $eligible->id)
        ->assertJsonMissing(['id' => $inactive->id]);
});

test('reassign and unassign require reasons and preserve complete appointment history', function () {
    $service = Service::factory()->create();
    $first = Staff::factory()->create();
    $second = Staff::factory()->create();
    $firstTeam = eligibleTeam($service, $first);
    $secondTeam = eligibleTeam($service, $second);
    $appointment = Appointment::factory()->create(['service_id' => $service, 'staff_id' => null]);
    $actor = assignmentUser();
    $assignments = app(MeetingAssignmentService::class);

    $assignments->assign($appointment, $firstTeam, $first, $actor);
    expect(fn () => $assignments->assign($appointment->fresh(), $secondTeam, $second, $actor))->toThrow(InvalidArgumentException::class, 'Alasan');
    $assignments->assign($appointment->fresh(), $secondTeam, $second, $actor, 'Pergantian piket');
    expect(fn () => $assignments->unassign($appointment->fresh(), $actor, null))->toThrow(InvalidArgumentException::class, 'Alasan');
    $assignments->unassign($appointment->fresh(), $actor, 'Dibatalkan petugas');

    expect(AssignmentHistory::pluck('action')->all())->toBe(['assigned', 'reassigned', 'unassigned']);
    expect(AssignmentHistory::where('action', 'unassigned')->sole())
        ->previous_team_id->toBe($secondTeam->id)
        ->previous_staff_id->toBe($second->id)
        ->new_team_id->toBeNull()
        ->new_staff_id->toBeNull()
        ->assigned_by->toBe($actor->id);
    expect($appointment->fresh())
        ->team_id->toBeNull()
        ->staff_id->toBeNull()
        ->assigned_by->toBeNull()
        ->assigned_at->toBeNull();
});

test('workflow guards reject partial new assignments but accept legacy staff-only records', function () {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service);
    eligibleTeam($service, $staff);
    $visit = Visit::factory()->create(['service_id' => $service, 'staff_id' => null, 'visit_status' => 'Created']);
    $appointment = Appointment::factory()->create(['service_id' => $service, 'staff_id' => $staff, 'team_id' => null, 'status' => 'Pending']);

    expect(fn () => app(VisitWorkflowService::class)->verify($visit))->toThrow(InvalidArgumentException::class, 'wajib ditetapkan');
    Storage::fake('assignment-letters');
    Storage::disk('assignment-letters')->put('legacy.pdf', 'test');
    $appointment->assignmentLetter()->create(['file_path' => 'legacy.pdf', 'file_name' => 'legacy.pdf', 'file_size' => 4]);
    app(AppointmentWorkflowService::class)->approve($appointment);
    expect($appointment->fresh()->status)->toBe('Approved');
});

test('meeting lists filter assignment state and include team data', function () {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create();
    $team = eligibleTeam($service, $staff);
    Visit::factory()->create(['service_id' => $service, 'team_id' => $team, 'staff_id' => $staff, 'assigned_at' => now()]);
    Visit::factory()->create(['service_id' => $service, 'team_id' => $team, 'staff_id' => $staff, 'assigned_at' => null]);
    Visit::factory()->create(['service_id' => $service, 'team_id' => null, 'staff_id' => null]);
    Appointment::factory()->create(['service_id' => $service, 'team_id' => $team, 'staff_id' => $staff, 'assigned_at' => now()]);
    Appointment::factory()->create(['service_id' => $service, 'team_id' => $team, 'staff_id' => $staff, 'assigned_at' => null]);
    Appointment::factory()->create(['service_id' => $service, 'team_id' => null, 'staff_id' => null]);

    $assignedVisits = app(VisitManagementService::class)->list(['assignment' => 'assigned', 'service_id' => $service->id], 10);
    $unassignedAppointments = app(AppointmentService::class)->list(['assignment' => 'unassigned', 'service_id' => $service->id], 10);

    expect($assignedVisits->total())->toBe(1)
        ->and($assignedVisits->first()->team->code)->toBe($team->code)
        ->and($unassignedAppointments->total())->toBe(2)
        ->and(app(VisitManagementService::class)->list(['assignment' => 'unassigned', 'service_id' => $service->id], 10)->total())->toBe(2)
        ->and(app(AppointmentService::class)->list(['assignment' => 'assigned', 'service_id' => $service->id], 10)->total())->toBe(1);
});

test('stale eligibility is rejected atomically for both meeting types', function (string $model, string $change) {
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $team = eligibleTeam($service, $staff);
    $meeting = $model::factory()->create(['service_id' => $service, 'staff_id' => null]);
    $actor = assignmentUser();

    match ($change) {
        'team inactive' => Team::findOrFail($team->id)->update(['is_active' => false]),
        'staff inactive' => Staff::findOrFail($staff->id)->update(['is_active' => false]),
        'team deleted' => Team::findOrFail($team->id)->delete(),
        'staff deleted' => Staff::findOrFail($staff->id)->delete(),
        'service inactive' => $service->update(['is_active' => false]),
        'mapping inactive' => $team->services()->updateExistingPivot($service->id, ['is_active' => false]),
        'membership inactive' => $team->staff()->updateExistingPivot($staff->id, ['is_active' => false]),
        'mapping removed' => $team->services()->detach($service),
        'membership removed' => $team->staff()->detach($staff),
    };

    expect(fn () => app(MeetingAssignmentService::class)->assign($meeting, $team, $staff, $actor))
        ->toThrow(InvalidArgumentException::class, match ($change) {
            'team inactive', 'team deleted', 'membership inactive', 'membership removed' => 'tepat satu tim aktif',
            'staff inactive', 'staff deleted' => 'bukan merupakan anggota aktif',
            'service inactive' => 'tidak aktif',
            'mapping inactive', 'mapping removed' => 'tidak memiliki wewenang',
        });
    expect($meeting->fresh())->staff_id->toBeNull()->team_id->toBeNull()->assigned_at->toBeNull();
    expect(AssignmentHistory::count())->toBe(0);
    Notification::assertNothingSent();
})->with(['visit' => [Visit::class], 'appointment' => [Appointment::class]])->with([
    'team inactive', 'staff inactive', 'team deleted', 'staff deleted', 'service inactive',
    'mapping inactive', 'membership inactive', 'mapping removed', 'membership removed',
]);

test('history cannot be updated or deleted through model', function (string $operation) {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create();
    $team = eligibleTeam($service, $staff);
    $visit = Visit::factory()->create(['service_id' => $service, 'staff_id' => null]);
    app(MeetingAssignmentService::class)->assign($visit, $team, $staff, assignmentUser());
    $history = AssignmentHistory::sole();

    expect(fn () => $operation === 'update' ? $history->update(['reason' => 'Tampered']) : $history->delete())
        ->toThrow(LogicException::class, 'immutable');
    expect(AssignmentHistory::sole()->reason)->toBeNull();
})->with(['update', 'delete']);

test('legacy visit without staff service mapping retains full workflow', function () {
    $staff = Staff::factory()->create(['is_active' => false]);
    $visit = Visit::factory()->create(['staff_id' => $staff, 'team_id' => null, 'assigned_at' => null, 'visit_status' => 'Created']);
    Storage::fake('assignment-letters');
    Storage::disk('assignment-letters')->put('legacy.pdf', 'test');
    $visit->assignmentLetter()->create(['file_path' => 'legacy.pdf', 'file_name' => 'legacy.pdf', 'file_size' => 4]);
    $workflow = app(VisitWorkflowService::class);
    $workflow->verify($visit);
    $workflow->startService($visit->fresh());
    $workflow->complete($visit->fresh());

    expect($visit->fresh()->visit_status)->toBe('Completed');
});

test('new team assignment never falls back to legacy visit validation', function (string $model) {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create();
    $team = eligibleTeam($service, $staff);
    $meeting = $model::factory()->create(['service_id' => $service, 'staff_id' => null]);
    $assignments = app(MeetingAssignmentService::class);
    $assignments->assign($meeting, $team, $staff, assignmentUser());
    $team->staff()->updateExistingPivot($staff->id, ['is_active' => false]);

    expect(fn () => $assignments->guardCompleteAssignment($meeting->fresh()))
        ->toThrow(InvalidArgumentException::class, 'bukan merupakan anggota aktif');
})->with(['visit' => [Visit::class], 'appointment' => [Appointment::class]]);

test('assignment rejects started meetings and leaves history unchanged', function (string $model) {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create();
    $team = eligibleTeam($service, $staff);
    $meeting = $model::factory()->create(['service_id' => $service, 'staff_id' => null, 'started_at' => now()]);
    $assignments = app(MeetingAssignmentService::class);
    $actor = assignmentUser();

    expect(fn () => $assignments->assign($meeting, $team, $staff, $actor))->toThrow(InvalidArgumentException::class, 'tidak dapat diubah');
    expect(fn () => $assignments->unassign($meeting, $actor, 'Reason'))->toThrow(InvalidArgumentException::class, 'tidak dapat diubah');
    expect(AssignmentHistory::count())->toBe(0);
})->with(['visit' => [Visit::class], 'appointment' => [Appointment::class]]);

test('assignment is idempotent and stale meeting instances retain accurate history', function () {
    $service = Service::factory()->create();
    $first = Staff::factory()->create();
    $second = Staff::factory()->create();
    $team = eligibleTeam($service, $first, $second);
    $visit = Visit::factory()->create(['service_id' => $service, 'staff_id' => null]);
    $actor = assignmentUser();
    $assignments = app(MeetingAssignmentService::class);
    $assignments->assign($visit, $team, $first, $actor);
    $assignedAt = $visit->fresh()->assigned_at;
    $assignments->assign($visit, $team, $first, $actor);
    expect(AssignmentHistory::count())->toBe(1);
    expect($visit->fresh()->assigned_at->equalTo($assignedAt))->toBeTrue();
    expect(fn () => $assignments->assign($visit, $team, $second, $actor, 'Replacement'))
        ->toThrow(ValidationException::class, 'Penugasan berubah');
    expect($visit->fresh()->staff_id)->toBe($first->id)
        ->and(AssignmentHistory::count())->toBe(1);
    expect(fn () => $assignments->assign($visit->fresh(), $team, $second, $actor))
        ->toThrow(InvalidArgumentException::class, 'Alasan');
    $assignments->assign($visit->fresh(), $team, $second, $actor, 'Replacement');
    expect(AssignmentHistory::where('action', 'reassigned')->sole())
        ->previous_staff_id->toBe($first->id)->new_staff_id->toBe($second->id);
});

test('partial team assignment cannot pass workflow guard', function (string $model, string $missing) {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create();
    $team = eligibleTeam($service, $staff);
    $meeting = $model::factory()->create([
        'service_id' => $service, 'staff_id' => $staff, 'team_id' => $team, 'assigned_at' => now(),
        'assigned_by' => assignmentUser()->id,
        $missing => null,
    ]);

    expect(fn () => app(MeetingAssignmentService::class)->guardCompleteAssignment($meeting))
        ->toThrow(InvalidArgumentException::class, 'wajib ditetapkan');
})->with(['visit' => [Visit::class], 'appointment' => [Appointment::class]])->with(['team_id', 'staff_id', 'assigned_at']);

test('legacy team snapshot without assignment metadata retains existing validation', function (string $model) {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create();
    $team = eligibleTeam($service, $staff);
    $meeting = $model::factory()->create([
        'service_id' => $service, 'staff_id' => $staff, 'team_id' => $team,
        'assigned_at' => null, 'assigned_by' => null,
    ]);
    app(MeetingAssignmentService::class)->guardCompleteAssignment($meeting);
    expect($meeting->fresh()->assigned_at)->toBeNull()
        ->and($meeting->fresh()->assigned_by)->toBeNull();
})->with([[Visit::class], [Appointment::class]]);

test('meeting assignment lookup columns have explicit indexes', function (string $table) {
    $indexes = collect(Schema::getIndexes($table));
    foreach (['staff_id', 'assigned_by', 'assigned_at'] as $column) {
        expect($indexes->contains(fn (array $index): bool => $index['columns'] === [$column]))->toBeTrue();
    }
})->with(['visits', 'appointments']);

test('inactive mapping or membership is never eligible and staff role cannot manage assignment', function () {
    $service = Service::factory()->create();
    $staff = Staff::factory()->create();
    $team = eligibleTeam($service, $staff);
    $team->services()->updateExistingPivot($service->id, ['is_active' => false]);
    $visit = Visit::factory()->create(['service_id' => $service, 'staff_id' => null]);

    expect(fn () => app(MeetingAssignmentService::class)->assign($visit, $team, $staff, assignmentUser()))
        ->toThrow(InvalidArgumentException::class, 'tidak memiliki wewenang');

    $this->actingAs(assignmentUser(RoleName::STAFF))->getJson(route('visits.assignment-options', $visit))->assertForbidden();
});
