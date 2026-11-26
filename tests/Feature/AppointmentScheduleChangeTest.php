<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AppointmentService;
use App\Services\AppointmentWorkflowService;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use App\Services\TeamManagementService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

function scheduleFixture(): array
{
    $staffUser = User::factory()->create();
    $staffUser->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create(['user_id' => $staffUser->id]);
    $service = Service::factory()->create();
    $team = Team::factory()->create(['is_active' => true]);
    $team->services()->attach($service->id, ['id' => (string) Str::ulid(), 'is_active' => true]);
    app(TeamManagementService::class)->addMember($team, $staff);
    $staff->services()->attach($service);
    $visitorUser = User::factory()->create();
    $visitorUser->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $visitorUser->id]);
    $original = Carbon::parse('2026-09-10 10:00:00');
    $appointment = app(AppointmentService::class)->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $original->format('Y-m-d H:i:s'),
    ]);
    app(MeetingAssignmentService::class)->assign($appointment, $team, $staff, $staffUser);

    Storage::fake('assignment-letters');
    $path = 'letters/test.pdf';
    Storage::disk('assignment-letters')->put($path, 'dummy content');
    $appointment->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'test.pdf',
        'file_size' => 100,
    ]);

    return [$appointment->fresh(), $staffUser, $staff, $visitorUser, $original, $team];
}

test('new and historical appointments expose correct schedule baseline state', function () {
    [$appointment, $staffUser] = scheduleFixture();

    expect($appointment->scheduled_at->equalTo($appointment->original_scheduled_at))->toBeTrue()
        ->and($appointment->hasChangedSchedule())->toBeFalse();

    app(AppointmentWorkflowService::class)->approve($appointment, actor: $staffUser);
    expect($appointment->fresh()->status)->toBe('Approved')
        ->and($appointment->fresh()->hasChangedSchedule())->toBeFalse();

    $historical = Appointment::factory()->create(['original_scheduled_at' => null]);
    expect($historical->hasChangedSchedule())->toBeFalse();
});

test('reschedule preserves original through multiple changes and detects return to baseline', function () {
    [$appointment, $staffUser, , , $original] = scheduleFixture();
    $workflow = app(AppointmentWorkflowService::class);

    $workflow->reschedule($appointment, '2026-09-10 13:00:00', actor: $staffUser);
    $appointment->refresh();
    expect($appointment->original_scheduled_at->equalTo($original))->toBeTrue()
        ->and($appointment->scheduled_at->hour)->toBe(13)
        ->and($appointment->hasChangedSchedule())->toBeTrue();

    $workflow->reschedule($appointment, '2026-09-10 15:00:00', actor: $staffUser);
    expect($appointment->fresh()->original_scheduled_at->equalTo($original))->toBeTrue()
        ->and($appointment->fresh()->scheduled_at->hour)->toBe(15)
        ->and($appointment->fresh()->hasChangedSchedule())->toBeTrue();

    $workflow->reschedule($appointment, $original->format('Y-m-d H:i:s'), actor: $staffUser);
    expect($appointment->fresh()->hasChangedSchedule())->toBeFalse();
});

test('visitor receives minimal changed schedule presentation after approval and refresh', function () {
    [$appointment, $staffUser, , $visitorUser, $original] = scheduleFixture();
    $workflow = app(AppointmentWorkflowService::class);
    $workflow->reschedule($appointment, '2026-09-12 13:00:00', actor: $staffUser);
    $workflow->approve($appointment, actor: $staffUser);

    $this->actingAs($visitorUser)->get(route('appointments.show', $appointment))->assertInertia(fn (Assert $page) => $page
        ->component('appointments/visitor/show')
        ->where('appointment.status', 'Approved')
        ->where('appointment.schedule_changed', true)
        ->where('appointment.original_scheduled_at', $original->toISOString())
        ->missing('appointment.logs'));
});

test('official assignment change does not alter schedule baseline and recipient can reschedule it', function () {
    [$appointment, $staffUser, , , $original, $team] = scheduleFixture();
    $recipientUser = User::factory()->create();
    $recipientUser->assignRole(RoleName::STAFF->value);
    $recipient = Staff::factory()->create(['user_id' => $recipientUser->id]);
    $recipient->services()->attach($appointment->service_id);
    app(TeamManagementService::class)->addMember($team, $recipient);
    $workflow = app(AppointmentWorkflowService::class);

    expect(fn () => $workflow->dispose($appointment, $recipient, null, $staffUser))
        ->toThrow(AuthorizationException::class);

    app(MeetingAssignmentService::class)->assign($appointment->fresh(), $team, $recipient, $staffUser, 'Penugasan ulang PIC');
    expect($appointment->fresh()->original_scheduled_at->equalTo($original))->toBeTrue()
        ->and($appointment->fresh()->scheduled_at->equalTo($original))->toBeTrue();

    $workflow->reschedule($appointment->fresh(), '2026-09-10 13:00:00', actor: $recipientUser);
    expect($appointment->fresh()->staff_id)->toBe($recipient->id)
        ->and($appointment->fresh()->original_scheduled_at->equalTo($original))->toBeTrue()
        ->and($appointment->fresh()->hasChangedSchedule())->toBeTrue();
});
