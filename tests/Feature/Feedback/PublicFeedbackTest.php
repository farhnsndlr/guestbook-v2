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
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

function createCompletedVisit(): Visit
{
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    return Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Completed',
        'completed_at' => now(),
    ]);
}

test('front office can view qr feedback payload on completed visit without feedback', function () {
    $fo = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE);
    $visit = createCompletedVisit();

    $response = $this->actingAs($fo)->get(route('visits.show', $visit));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('visits/show')
        ->has('feedbackQr')
        ->where('feedbackQr.url', url('/feedback/'.$visit->feedback_token))
        ->has('feedbackQr.svg')
    );
});

test('qr feedback is not generated for non-completed visit', function () {
    $fo = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE);
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'In Service',
    ]);

    $response = $this->actingAs($fo)->get(route('visits.show', $visit));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('visits/show')
        ->where('feedbackQr', null)
    );
});

test('qr feedback is not generated for visit that already has feedback', function () {
    $fo = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE);
    $visit = createCompletedVisit();
    Feedback::factory()->create(['visit_id' => $visit->id, 'rating' => 5]);

    $response = $this->actingAs($fo)->get(route('visits.show', $visit));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('visits/show')
        ->where('feedbackSubmitted', true)
        ->where('feedbackQr', null)
    );
});

test('staff owner receives same qr feedback payload for completed walk-in', function () {
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $staffUser = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $staff->update(['user_id' => $staffUser->id]);

    $visit = Visit::factory()->create([
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Completed',
        'completed_at' => now(),
    ]);

    $response = $this->actingAs($staffUser)->get(route('visits.show', $visit));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('visits/show')
        ->where('layout_variant', 'staff')
        ->where('feedbackSubmitted', false)
        ->where('feedbackQr.url', route('public.feedback.show', $visit->feedback_token))
        ->has('feedbackQr.svg')
    );
});

test('staff cannot view qr feedback for another staff visit', function () {
    $owner = Staff::factory()->create(['user_id' => User::factory()->create()->assignRole(RoleName::STAFF->value)->id]);
    $other = User::factory()->create()->assignRole(RoleName::STAFF->value);
    Staff::factory()->create(['user_id' => $other->id]);
    $visit = Visit::factory()->walkIn()->completed()->create(['staff_id' => $owner->id]);

    $this->actingAs($other)->get(route('visits.show', $visit))->assertForbidden();
});

test('staff receives no qr before completion or for appointment visit', function (string $status, string $source) {
    $user = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create(['user_id' => $user->id]);
    $visit = Visit::factory()->create([
        'staff_id' => $staff->id,
        'visit_status' => $status,
        'visit_source' => $source,
        'completed_at' => $status === 'Completed' ? now() : null,
    ]);

    $this->actingAs($user)->get(route('visits.show', $visit))
        ->assertInertia(fn (Assert $page) => $page->where('feedbackQr', null));
})->with([
    ['Created', 'Walk-in'],
    ['Waiting', 'Walk-in'],
    ['In Service', 'Walk-in'],
    ['Cancelled', 'Walk-in'],
    ['Completed', 'Appointment'],
]);

test('unauthenticated visitor can open public feedback page with valid token', function () {
    $visit = createCompletedVisit();

    $response = $this->get(route('public.feedback.show', $visit->feedback_token));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/feedback')
        ->where('token', $visit->feedback_token)
        ->where('status', 'ready')
        ->where('visit.activity_type', 'Kunjungan Langsung')
        ->has('visit.service_name')
        ->missing('visit.staff_name')
        ->missing('visit.staff')
        ->missing('visit.staff_id')
        ->has('visit.completed_at_formatted')
    );
});

test('public appointment feedback uses same page with appointment activity label', function () {
    $appointment = Appointment::factory()->create([
        'status' => 'Completed',
        'completed_at' => now(),
        'feedback_token' => 'appointment-public-feedback-token',
    ]);

    $this->get(route('public.feedback.show', $appointment->feedback_token))
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/feedback')
            ->where('status', 'ready')
            ->where('visit.activity_type', 'Janji Temu'));
});

test('invalid feedback token returns 404', function () {
    $response = $this->get(route('public.feedback.show', 'invalid-token-12345'));

    $response->assertNotFound();
});

test('public feedback page shows not_completed status for unfinished visit', function () {
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'In Service',
    ]);

    $response = $this->get(route('public.feedback.show', $visit->feedback_token));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/feedback')
        ->where('status', 'not_completed')
    );
});

test('unauthenticated visitor can submit public feedback for completed visit', function () {
    $visit = createCompletedVisit();

    $response = $this->post(route('public.feedback.store', $visit->feedback_token), [
        'rating' => 5,
        'comment' => 'Pelayanan sangat cepat dan memuaskan.',
    ]);

    $response->assertRedirect(route('public.feedback.show', $visit->feedback_token));
    $response->assertSessionHas('success');

    $feedback = $visit->fresh()->feedback;
    expect($feedback)->not->toBeNull()
        ->and($feedback->rating)->toBe(5)
        ->and($feedback->comment)->toBe('Pelayanan sangat cepat dan memuaskan.')
        ->and($feedback->submitted_at)->not->toBeNull();
});

test('cannot submit public feedback for non-completed visit', function () {
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Waiting',
    ]);

    $response = $this->post(route('public.feedback.store', $visit->feedback_token), [
        'rating' => 4,
    ]);

    $response->assertRedirect(route('public.feedback.show', $visit->feedback_token));
    $response->assertSessionHas('error');
    expect($visit->fresh()->feedback)->toBeNull();
});

test('cannot submit duplicate feedback for same visit via public endpoint', function () {
    $visit = createCompletedVisit();
    Feedback::factory()->create(['visit_id' => $visit->id, 'rating' => 4]);

    $response = $this->post(route('public.feedback.store', $visit->feedback_token), [
        'rating' => 5,
    ]);

    $response->assertRedirect(route('public.feedback.show', $visit->feedback_token));
    $response->assertSessionHas('error');
});

test('public feedback page shows already_submitted status when feedback exists', function () {
    $visit = createCompletedVisit();
    Feedback::factory()->create([
        'visit_id' => $visit->id,
        'rating' => 4,
        'comment' => 'Bagus sekali',
        'submitted_at' => now(),
    ]);

    $response = $this->get(route('public.feedback.show', $visit->feedback_token));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('public/feedback')
        ->where('status', 'already_submitted')
        ->where('existingFeedback.rating', 4)
        ->where('existingFeedback.comment', 'Bagus sekali')
    );
});

test('rating validation rules work for public feedback', function () {
    $visit = createCompletedVisit();

    $this->post(route('public.feedback.store', $visit->feedback_token), ['rating' => 0])
        ->assertSessionHasErrors('rating');

    $this->post(route('public.feedback.store', $visit->feedback_token), ['rating' => 6])
        ->assertSessionHasErrors('rating');

    $this->post(route('public.feedback.store', $visit->feedback_token), [
        'rating' => 4,
        'comment' => str_repeat('a', 5001),
    ])->assertSessionHasErrors('comment');
});
