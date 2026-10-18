<?php

use App\Enums\RoleName;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AppointmentWorkflowService;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
    Storage::fake('assignment-letters');
});

function workflowSetup(): array
{
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $team = Team::factory()->create(['is_active' => true]);
    $team->services()->attach($service, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $staff = Staff::factory()->create(['is_active' => true]);
    app(TeamManagementService::class)->addMember($team, $staff);
    app(StaffAssignmentService::class)->assign($staff, $service->id);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => null,
        'team_id' => null,
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    $actor = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    app(MeetingAssignmentService::class)->assign($appointment, $team, $staff, $actor);
    $appointment->refresh();

    Storage::disk('assignment-letters')->put("appointment-letters/{$appointment->id}.pdf", 'pdf-content');
    $appointment->assignmentLetter()->create([
        'file_path' => "appointment-letters/{$appointment->id}.pdf",
        'file_name' => 'surat-tugas-app.pdf',
        'file_size' => 1024,
    ]);

    return [$appointment, $staff];
}

/** Create a Staff-role user linked to the given Staff profile. */
function staffUser(Staff $profile): User
{
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $profile->update(['user_id' => $user->id]);

    return $user;
}

test('staff can approve a pending appointment', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.approve', $appointment));

    $response->assertRedirect();
    $response->assertSessionHas('success');
    expect($appointment->fresh()->status)->toBe('Approved');
    expect($appointment->fresh()->logs)->toHaveCount(1);
    expect($appointment->fresh()->logs->first()->new_status)->toBe('Approved');
});

test('administrator can approve a pending appointment', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$appointment] = workflowSetup();

    $response = $this->actingAs($admin)->post(route('appointments.approve', $appointment));
    $response->assertRedirect();
    expect($appointment->fresh()->status)->toBe('Approved');
});

test('staff can reject a pending appointment with reason', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.reject', $appointment), [
        'reason' => 'Jadwal tidak sesuai',
    ]);

    $response->assertRedirect();
    $appointment->refresh();
    expect($appointment->status)->toBe('Rejected');
    expect($appointment->rejection_reason)->toBe('Jadwal tidak sesuai');
    expect($appointment->logs)->toHaveCount(1);
});

test('rejection without reason is blocked', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.reject', $appointment), ['reason' => '']);
    $response->assertRedirect();
    $response->assertSessionHas('error');
});

test('staff cannot cancel a pending appointment', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.cancel', $appointment));

    $response->assertForbidden();
    expect($appointment->fresh()->status)->toBe('Pending');
    expect($appointment->fresh()->logs)->toHaveCount(0);
});

test('staff can reschedule and appointment returns to pending', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $newDate = now()->next(Carbon::WEDNESDAY)->addWeek()->setTime(10, 0)->format('Y-m-d\TH:i');

    $response = $this->actingAs($user)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => $newDate,
    ]);

    $response->assertRedirect();
    $appointment->refresh();
    expect($appointment->status)->toBe('Pending');
    expect($appointment->scheduled_at->format('Y-m-d\TH:i'))->toBe($newDate);
    // 2 logs: Rescheduled + back to Pending
    expect($appointment->logs)->toHaveCount(2);
});

test('staff cannot mark no show on approved appointment', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);
    $appointment->update(['status' => 'Approved']);

    $response = $this->actingAs($user)->post(route('appointments.no-show', $appointment));

    $response->assertForbidden();
    expect($appointment->fresh()->status)->toBe('Approved');
    expect($appointment->fresh()->logs)->toHaveCount(0);
});

test('no show only valid from approved', function () {
    [$appointment] = workflowSetup();
    $user = User::factory()->create();
    $user->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($user)->post(route('appointments.no-show', $appointment));
    $response->assertRedirect();
    $response->assertSessionHas('error');
});

test('cannot approve an already approved appointment', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);
    $appointment->update(['status' => 'Approved']);

    $response = $this->actingAs($user)->post(route('appointments.approve', $appointment));
    $response->assertRedirect();
    $response->assertSessionHas('error');
});

test('cannot approve a rejected appointment', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);
    $appointment->update(['status' => 'Rejected']);

    $response = $this->actingAs($user)->post(route('appointments.approve', $appointment));
    $response->assertRedirect();
    $response->assertSessionHas('error');
});

test('log records include actor information', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $this->actingAs($user)->post(route('appointments.approve', $appointment));

    $log = $appointment->fresh()->logs->first();
    expect((int) $log->actor_id)->toBe($user->id);
    expect($log->actor_type)->toBe(User::class);
});

test('front office cannot execute workflow actions', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$appointment] = workflowSetup();

    $this->actingAs($fo)->post(route('appointments.approve', $appointment))
        ->assertForbidden();
});

test('registered visitor cannot execute workflow actions', function () {
    $visitorUser = User::factory()->create();
    $visitorUser->assignRole(RoleName::REGISTERED_VISITOR->value);
    [$appointment] = workflowSetup();

    $this->actingAs($visitorUser)->post(route('appointments.approve', $appointment))
        ->assertForbidden();
});

test('staff cannot reschedule to a past datetime', function () {
    $this->travelTo(now()->startOfMinute());

    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => now()->subMinute()->format('Y-m-d\TH:i'),
    ]);

    $response->assertSessionHasErrors('scheduled_at');
    expect($appointment->fresh()->status)->toBe('Pending');
    expect($appointment->fresh()->logs)->toHaveCount(0);
});

test('staff cannot reschedule to exactly now', function () {
    $this->travelTo(now()->startOfMinute());

    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => now()->format('Y-m-d\TH:i'),
    ]);

    $response->assertSessionHasErrors('scheduled_at');
    expect($appointment->fresh()->status)->toBe('Pending');
    expect($appointment->fresh()->logs)->toHaveCount(0);
});

test('staff can reschedule to a future datetime', function () {
    $this->travelTo(now()->startOfMinute());

    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $newDate = now()->next(Carbon::TUESDAY)->setTime(10, 0)->format('Y-m-d\TH:i');

    $response = $this->actingAs($user)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => $newDate,
    ]);

    $response->assertSessionHas('success');
    $appointment->refresh();
    expect($appointment->status)->toBe('Pending');
    expect($appointment->scheduled_at->format('Y-m-d\TH:i'))->toBe($newDate);
    expect($appointment->logs)->toHaveCount(2);
});

test('staff cannot reschedule appointment to Friday, Saturday, or Sunday', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);

    $friday = now()->next(Carbon::FRIDAY)->setTime(10, 0)->format('Y-m-d\TH:i');

    $response = $this->actingAs($user)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => $friday,
    ]);

    $response->assertSessionHasErrors(['scheduled_at' => 'Pertemuan hanya dapat dijadwalkan pada hari Senin–Kamis.']);
    expect($appointment->fresh()->status)->toBe('Pending');
});

test('staff can start an approved appointment before scheduled time', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);
    $scheduledAt = now()->addHours(2);
    $appointment->update([
        'status' => 'Approved',
        'scheduled_at' => $scheduledAt,
    ]);

    $response = $this->actingAs($user)->post(route('appointments.start', $appointment));

    $response->assertRedirect()->assertSessionHas('success');
    expect($appointment->fresh()->status)->toBe('In Progress')
        ->and($appointment->fresh()->started_at)->not->toBeNull()
        ->and($appointment->fresh()->scheduled_at->format('Y-m-d H:i:s'))->toBe($scheduledAt->format('Y-m-d H:i:s'));
});

test('staff can start an approved appointment when scheduled time arrives or has passed', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);
    $appointment->update([
        'status' => 'Approved',
        'scheduled_at' => now()->subMinutes(10),
    ]);

    $response = $this->actingAs($user)->post(route('appointments.start', $appointment));

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $appointment->refresh();
    expect($appointment->status)->toBe('In Progress');
    expect($appointment->started_at)->not->toBeNull();
    expect($appointment->logs)->toHaveCount(1);
    expect($appointment->logs->first()->new_status)->toBe('In Progress');
});

test('administrator can start an approved appointment when scheduled time arrives or has passed', function () {
    [$appointment] = workflowSetup();
    $appointment->update([
        'status' => 'Approved',
        'scheduled_at' => now()->subMinutes(5),
    ]);
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($admin)->post(route('appointments.start', $appointment));

    $response->assertRedirect();
    expect($appointment->fresh()->status)->toBe('In Progress');
});

test('administrator can start an approved appointment before scheduled time', function () {
    [$appointment] = workflowSetup();
    $appointment->update([
        'status' => 'Approved',
        'scheduled_at' => now()->addHours(3),
    ]);
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($admin)->post(route('appointments.start', $appointment));

    $response->assertRedirect()->assertSessionHas('success');
    expect($appointment->fresh()->status)->toBe('In Progress');
});

test('staff cannot start a pending or rejected appointment', function () {
    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);
    $appointment->update(['scheduled_at' => now()->subMinutes(10)]);

    $response = $this->actingAs($user)->post(route('appointments.start', $appointment));
    $response->assertRedirect()->assertSessionHas('error');
    expect($appointment->fresh()->status)->toBe('Pending');

    $appointment->update(['status' => 'Rejected']);
    $response = $this->actingAs($user)->post(route('appointments.start', $appointment));
    $response->assertRedirect()->assertSessionHas('error');
});

test('staff can complete an in-progress appointment and instant feedback email is sent', function () {
    Mail::fake();

    [$appointment, $staff] = workflowSetup();
    $user = staffUser($staff);
    $appointment->update(['status' => 'In Progress', 'started_at' => now()->subMinutes(30)]);

    $response = $this->actingAs($user)->post(route('appointments.complete', $appointment));

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $appointment->refresh();
    expect($appointment->status)->toBe('Completed');
    expect($appointment->completed_at)->not->toBeNull();
    expect($appointment->feedback_token)->not->toBeNull();
    expect($appointment->feedback_email_sent_at)->not->toBeNull();
    expect($appointment->logs)->toHaveCount(1);
    expect($appointment->logs->first()->new_status)->toBe('Completed');

    Mail::assertSent(NotificationMail::class, function ($mail) use ($appointment) {
        return $mail->hasTo($appointment->visitor->email)
            && str_contains($mail->title, 'Bagaimana Pengalaman Anda')
            && str_contains($mail->url, $appointment->feedback_token);
    });
});

test('visitor cannot start or complete appointment', function () {
    [$appointment] = workflowSetup();
    $appointment->update(['status' => 'Approved']);

    $visitorUser = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);

    $this->actingAs($visitorUser)->post(route('appointments.start', $appointment))
        ->assertForbidden();

    $appointment->update(['status' => 'In Progress']);

    $this->actingAs($visitorUser)->post(route('appointments.complete', $appointment))
        ->assertForbidden();
});

test('front office cannot start but can complete appointment', function () {
    [$appointment] = workflowSetup();
    $appointment->update(['status' => 'Approved']);

    $fo = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);

    $this->actingAs($fo)->post(route('appointments.start', $appointment))
        ->assertForbidden();

    $appointment->update(['status' => 'In Progress']);

    $this->actingAs($fo)->post(route('appointments.complete', $appointment))
        ->assertSessionHas('success');
    expect($appointment->fresh()->status)->toBe('Completed');
});

test('unassigned staff cannot start or complete another staff appointment', function () {
    [$appointment, $staffA] = workflowSetup();
    $appointment->update(['status' => 'Approved']);

    $staffB = Staff::factory()->create(['is_active' => true]);
    $userB = staffUser($staffB);

    $this->actingAs($userB)->post(route('appointments.start', $appointment))
        ->assertForbidden();

    $appointment->update(['status' => 'In Progress']);

    $this->actingAs($userB)->post(route('appointments.complete', $appointment))
        ->assertForbidden();
});

test('feedback email is sent at most once and prevents duplicate execution', function () {
    Mail::fake();

    [$appointment] = workflowSetup();
    $token = Str::random(32);
    $appointment->update([
        'status' => 'Completed',
        'completed_at' => now(),
        'feedback_token' => $token,
        'feedback_email_sent_at' => null,
    ]);

    $workflowService = app(AppointmentWorkflowService::class);
    $workflowService->sendFeedbackEmail($appointment);

    Mail::assertSent(NotificationMail::class, function ($mail) use ($appointment, $token) {
        return $mail->hasTo($appointment->visitor->email)
            && str_contains($mail->title, 'Bagaimana Pengalaman Anda')
            && str_contains($mail->url, $token);
    });

    $appointment->refresh();
    expect($appointment->feedback_email_sent_at)->not->toBeNull();

    // Second execution should do nothing due to feedback_email_sent_at check
    Mail::fake();
    $workflowService->sendFeedbackEmail($appointment);

    Mail::assertNothingSent();
});

test('visitor can submit feedback for completed appointment', function () {
    [$appointment, $staff] = workflowSetup();
    $visitorUser = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    $appointment->visitor->update(['user_id' => $visitorUser->id]);

    $appointment->update([
        'status' => 'Completed',
        'completed_at' => now(),
    ]);

    $response = $this->actingAs($visitorUser)->post(route('feedback.appointment.store', $appointment), [
        'rating' => 5,
        'comment' => 'Pelayanan janji temu sangat memuaskan dan cepat.',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    expect($appointment->fresh()->feedback)->not->toBeNull();
    expect($appointment->fresh()->feedback->rating)->toBe(5);
    expect($appointment->fresh()->feedback->comment)->toBe('Pelayanan janji temu sangat memuaskan dan cepat.');
});

test('cannot submit feedback twice for the same appointment', function () {
    [$appointment] = workflowSetup();
    $visitorUser = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    $appointment->visitor->update(['user_id' => $visitorUser->id]);

    $appointment->update([
        'status' => 'Completed',
        'completed_at' => now(),
    ]);

    $this->actingAs($visitorUser)->post(route('feedback.appointment.store', $appointment), [
        'rating' => 5,
        'comment' => 'First feedback',
    ])->assertRedirect();

    $response = $this->actingAs($visitorUser)->post(route('feedback.appointment.store', $appointment), [
        'rating' => 4,
        'comment' => 'Second feedback attempt',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error');
    expect($appointment->fresh()->feedback->rating)->toBe(5);
});

test('public feedback can be submitted via appointment feedback token', function () {
    [$appointment] = workflowSetup();
    $token = Str::random(32);
    $appointment->update([
        'status' => 'Completed',
        'completed_at' => now(),
        'feedback_token' => $token,
    ]);

    // View public feedback page
    $this->get(route('public.feedback.show', $token))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('public/feedback')
            ->where('token', $token)
            ->where('status', 'ready')
            ->where('visit.service_name', $appointment->service->name),
        );

    // Submit public feedback
    $response = $this->post(route('public.feedback.store', $token), [
        'rating' => 5,
        'comment' => 'Public feedback from appointment token',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');
    expect($appointment->fresh()->feedback)->not->toBeNull();
    expect($appointment->fresh()->feedback->rating)->toBe(5);
});

test('appointment approval fails if assignment letter relation missing', function () {
    [$appointment, $staff] = workflowSetup();
    $appointment->assignmentLetter()->delete();
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.approve', $appointment), [
        'scheduled_at' => now()->addDay()->format('Y-m-d H:i:s'),
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error', 'Surat tugas belum tersedia.');
    expect($appointment->fresh()->status)->toBe('Pending');
});

test('appointment approval fails if assignment letter relation is soft deleted', function () {
    [$appointment, $staff] = workflowSetup();
    $appointment->assignmentLetter->delete();
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.approve', $appointment), [
        'scheduled_at' => now()->addDay()->format('Y-m-d H:i:s'),
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error', 'Surat tugas belum tersedia.');
    expect($appointment->fresh()->status)->toBe('Pending');
});

test('appointment approval fails if physical file missing from storage', function () {
    [$appointment, $staff] = workflowSetup();
    Storage::disk('assignment-letters')->delete("appointment-letters/{$appointment->id}.pdf");
    $user = staffUser($staff);

    $response = $this->actingAs($user)->post(route('appointments.approve', $appointment), [
        'scheduled_at' => now()->addDay()->format('Y-m-d H:i:s'),
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error', 'Berkas surat tugas tidak ditemukan atau tidak dapat diverifikasi.');
    expect($appointment->fresh()->status)->toBe('Pending');
});
