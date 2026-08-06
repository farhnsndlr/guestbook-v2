<?php

use App\Enums\RoleName;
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
    [$visit] = fbSetup('Completed');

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

test('cannot submit duplicate feedback', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE);
    [$visit] = fbSetup('Completed');

    Feedback::factory()->create(['visit_id' => $visit->id, 'rating' => 4, 'submitted_at' => now()]);

    $this->actingAs($fo)->post(route('feedback.store', $visit), ['rating' => 3])
        ->assertRedirect()
        ->assertSessionHas('error');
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

test('management can view feedback', function () {
    $mgmt = User::factory()->create()->assignRole(RoleName::MANAGEMENT);
    [$visit] = fbSetup('Completed');
    Feedback::factory()->create(['visit_id' => $visit->id, 'rating' => 5]);

    $this->actingAs($mgmt)->get(route('feedback.index'))->assertOk();
});

test('admin can delete feedback', function () {
    $admin = User::factory()->create();
    $admin->email_verified_at = now(); $admin->save();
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
