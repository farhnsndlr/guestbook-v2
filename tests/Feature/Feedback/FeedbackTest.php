<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Database\QueryException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

function fbSetup(string $visitStatus = 'Completed'): array
{
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => $visitStatus,
        'completed_at' => $visitStatus === 'Completed' ? now() : null,
    ]);

    return [$visit];
}

test('front office can submit feedback on completed visit', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE);
    [$visit] = fbSetup('Completed');

    $response = $this->actingAs($fo)->post(route('feedback.store', $visit), [
        'rating' => 4,
        'comment' => 'Pelayanan baik.',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');
    expect($visit->fresh()->feedback)->not->toBeNull();
    expect($visit->fresh()->feedback->rating)->toBe(4);
});

test('registered visitor can submit feedback', function () {
    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR);
    $visitor = Visitor::factory()->create(['user_id' => $rv->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);

    $this->actingAs($rv)->post(route('feedback.store', $visit), ['rating' => 5])
        ->assertRedirect();
    expect($visit->fresh()->feedback)->not->toBeNull();
});

test('cannot submit feedback on non-completed visit', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE);
    [$visit] = fbSetup('In Service');

    $this->actingAs($fo)->post(route('feedback.store', $visit), ['rating' => 3])
        ->assertRedirect()
        ->assertSessionHas('error');
    expect($visit->fresh()->feedback)->toBeNull();
});

test('separate requests cannot submit duplicate feedback', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE);
    [$visit] = fbSetup('Completed');

    $this->actingAs($fo)->post(route('feedback.store', $visit), ['rating' => 4])
        ->assertSessionHas('success');
    $this->flushSession();
    $this->actingAs($fo)->post(route('feedback.store', $visit), [
        'rating' => 3,
        'visit_id' => Visit::factory()->create()->id,
        'visitor_id' => Visitor::factory()->create()->id,
        'user_id' => User::factory()->create()->id,
        'feedback_id' => Feedback::factory()->make()->id,
    ])->assertSessionHas('error', 'Feedback untuk kunjungan ini sudah diberikan sebelumnya.');

    expect(Feedback::where('visit_id', $visit->id)->count())->toBe(1);
});

test('database unique constraint prevents duplicate feedback for one visit', function () {
    [$visit] = fbSetup('Completed');
    Feedback::factory()->create(['visit_id' => $visit->id]);

    expect(fn () => Feedback::factory()->create(['visit_id' => $visit->id]))
        ->toThrow(QueryException::class);
});

test('rating must be between 1 and 5', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE);
    [$visit] = fbSetup('Completed');

    $this->actingAs($fo)->post(route('feedback.store', $visit), ['rating' => 0])
        ->assertSessionHasErrors('rating');
    $this->actingAs($fo)->post(route('feedback.store', $visit), ['rating' => 6])
        ->assertSessionHasErrors('rating');
});

test('admin can view feedback list', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visit] = fbSetup('Completed');
    Feedback::factory()->create(['visit_id' => $visit->id, 'rating' => 5]);

    $response = $this->actingAs($admin)->get(route('feedback.index'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->component('feedback/index')->has('feedback.data', 1));
});

test('admin can delete feedback', function () {
    $admin = User::factory()->create();
    $admin->email_verified_at = now();
    $admin->save();
    $admin->assignRole(RoleName::ADMINISTRATOR);
    [$visit] = fbSetup('Completed');
    $feedback = Feedback::factory()->create(['visit_id' => $visit->id, 'rating' => 4]);

    $this->actingAs($admin)->delete(route('feedback.destroy', $feedback))
        ->assertRedirect();
    $this->assertSoftDeleted('feedback', ['id' => $feedback->id]);
});

test('unauthenticated cannot submit feedback', function () {
    [$visit] = fbSetup('Completed');
    $this->post(route('feedback.store', $visit), ['rating' => 3])
        ->assertRedirect(route('login'));
});

// ── SECURITY: Cross-owner submission ──

test('registered visitor cannot submit feedback for another visitors visit', function () {
    $rvA = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitorA = Visitor::factory()->create(['user_id' => $rvA->id]);

    $rvB = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitorB = Visitor::factory()->create(['user_id' => $rvB->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visitB = Visit::factory()->create([
        'visitor_id' => $visitorB->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);

    $response = $this->actingAs($rvA)->post(route('feedback.store', $visitB), ['rating' => 5]);

    $response->assertRedirect();
    $response->assertSessionHas('error');
    expect($visitB->fresh()->feedback)->toBeNull();
});

// ── SECURITY: Index scoping ──

test('registered visitor sees only own feedback on index', function () {
    $rvA = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitorA = Visitor::factory()->create(['user_id' => $rvA->id]);

    $rvB = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitorB = Visitor::factory()->create(['user_id' => $rvB->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visitA = Visit::factory()->create([
        'visitor_id' => $visitorA->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);
    $visitB = Visit::factory()->create([
        'visitor_id' => $visitorB->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);

    Feedback::factory()->create(['visit_id' => $visitA->id, 'rating' => 4, 'comment' => 'Feedback A']);
    Feedback::factory()->create(['visit_id' => $visitB->id, 'rating' => 2, 'comment' => 'Feedback B']);

    $response = $this->actingAs($rvA)->get(route('feedback.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->has('feedback.data', 1)
        ->where('feedback.data.0.comment', 'Feedback A')
    );
});

// ── SECURITY: Show authorization ──

test('registered visitor can view detail of own feedback', function () {
    $rv = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitor = Visitor::factory()->create(['user_id' => $rv->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);
    $feedback = Feedback::factory()->create(['visit_id' => $visit->id, 'rating' => 5]);

    $this->actingAs($rv)->get(route('feedback.show', $feedback))->assertOk();
});

test('registered visitor cannot view detail of another visitors feedback', function () {
    $rvA = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitorA = Visitor::factory()->create(['user_id' => $rvA->id]);

    $rvB = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitorB = Visitor::factory()->create(['user_id' => $rvB->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visitB = Visit::factory()->create([
        'visitor_id' => $visitorB->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);
    $feedbackB = Feedback::factory()->create(['visit_id' => $visitB->id, 'rating' => 3]);

    $this->actingAs($rvA)->get(route('feedback.show', $feedbackB))->assertForbidden();
});

// ── SECURITY: Delete authorization ──

test('registered visitor cannot delete feedback', function () {
    $rv = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitor = Visitor::factory()->create(['user_id' => $rv->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);
    $feedback = Feedback::factory()->create(['visit_id' => $visit->id, 'rating' => 4]);

    $this->actingAs($rv)->delete(route('feedback.destroy', $feedback))->assertForbidden();
    $this->assertNotSoftDeleted('feedback', ['id' => $feedback->id]);
});

// ── Admin regression ──

test('admin can still view all feedback', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $rvA = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitorA = Visitor::factory()->create(['user_id' => $rvA->id]);

    $rvB = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitorB = Visitor::factory()->create(['user_id' => $rvB->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visitA = Visit::factory()->create([
        'visitor_id' => $visitorA->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);
    $visitB = Visit::factory()->create([
        'visitor_id' => $visitorB->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);
    Feedback::factory()->create(['visit_id' => $visitA->id, 'rating' => 5]);
    Feedback::factory()->create(['visit_id' => $visitB->id, 'rating' => 3]);

    $this->actingAs($admin)->get(route('feedback.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('feedback.data', 2));
});

test('admin can delete feedback with feedback.delete permission', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visit] = fbSetup('Completed');
    $feedback = Feedback::factory()->create(['visit_id' => $visit->id, 'rating' => 4]);

    $this->actingAs($admin)->delete(route('feedback.destroy', $feedback))
        ->assertRedirect();
    $this->assertSoftDeleted('feedback', ['id' => $feedback->id]);
});

// ── Validation ──

test('comment exceeding max length is rejected', function () {
    $fo = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE);
    [$visit] = fbSetup('Completed');

    $this->actingAs($fo)->post(route('feedback.store', $visit), [
        'rating' => 3,
        'comment' => str_repeat('a', 5001),
    ])->assertSessionHasErrors('comment');
});

// ── Eligible Visits ──

test('registered visitor sees eligible completed visit without feedback', function () {
    $rv = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitor = Visitor::factory()->create(['user_id' => $rv->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);

    $response = $this->actingAs($rv)->get(route('feedback.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->has('eligibleVisits', 1)
        ->where('eligibleVisits.0.id', $visit->id)
    );
});

test('registered visitor does not see completed visit that already has feedback', function () {
    $rv = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitor = Visitor::factory()->create(['user_id' => $rv->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);
    Feedback::factory()->create(['visit_id' => $visit->id, 'rating' => 5]);

    $response = $this->actingAs($rv)->get(route('feedback.index'));

    $response->assertInertia(fn (Assert $page) => $page
        ->has('eligibleVisits', 0)
        ->has('feedback.data', 1)
    );
});

test('eligible visits do not include another visitors visits', function () {
    $rvA = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitorA = Visitor::factory()->create(['user_id' => $rvA->id]);

    $rvB = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitorB = Visitor::factory()->create(['user_id' => $rvB->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    Visit::factory()->create([
        'visitor_id' => $visitorA->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);
    Visit::factory()->create([
        'visitor_id' => $visitorB->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);

    $response = $this->actingAs($rvA)->get(route('feedback.index'));

    $response->assertInertia(fn (Assert $page) => $page
        ->has('eligibleVisits', 1)
    );
});

test('appointment-generated visit is not offered separately from its appointment', function () {
    $user = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'staff_id' => $staff->id,
        'status' => 'Completed',
        'completed_at' => now(),
    ]);
    Visit::factory()->create([
        'appointment_id' => $appointment->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'staff_id' => $staff->id,
        'visit_status' => 'Completed',
        'completed_at' => $appointment->completed_at,
    ]);
    Feedback::factory()->create(['appointment_id' => $appointment->id, 'visit_id' => null]);

    $this->actingAs($user)->get(route('feedback.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('feedback.data', 1)
            ->where('feedback.data.0.appointment_id', $appointment->id)
            ->has('eligibleAppointments', 0)
            ->has('eligibleVisits', 0)
        );
});

test('visit and appointment with matching display data remain separate by activity id', function () {
    $user = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $completedAt = now();
    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'staff_id' => $staff->id,
        'visit_status' => 'Completed',
        'completed_at' => $completedAt,
    ]);
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'staff_id' => $staff->id,
        'status' => 'Completed',
        'completed_at' => $completedAt,
    ]);
    Feedback::factory()->create(['visit_id' => $visit->id]);

    $this->actingAs($user)->get(route('feedback.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('feedback.data', 1)
            ->where('feedback.data.0.visit_id', $visit->id)
            ->has('eligibleVisits', 0)
            ->has('eligibleAppointments', 1)
            ->where('eligibleAppointments.0.id', $appointment->id)
        );
});

test('submitting appointment feedback moves it from eligible activities to feedback history', function () {
    $user = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'status' => 'Completed',
        'completed_at' => now(),
    ]);

    $this->actingAs($user)->post(route('feedback.appointment.store', $appointment), [
        'rating' => 4,
        'comment' => 'Pelayanan baik.',
    ])->assertSessionHas('success');

    $this->actingAs($user)->get(route('feedback.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('feedback.data', 1)
            ->where('feedback.data.0.appointment_id', $appointment->id)
            ->has('eligibleAppointments', 0)
        );
});

test('incomplete visits are not eligible for feedback', function () {
    $rv = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitor = Visitor::factory()->create(['user_id' => $rv->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    foreach (['Created', 'Verified', 'Checked-in', 'Waiting', 'In Service'] as $status) {
        Visit::factory()->create([
            'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
            'visit_source' => 'Walk-in', 'visit_status' => $status,
        ]);
    }

    $response = $this->actingAs($rv)->get(route('feedback.index'));

    $response->assertInertia(fn (Assert $page) => $page
        ->has('eligibleVisits', 0)
    );
});
