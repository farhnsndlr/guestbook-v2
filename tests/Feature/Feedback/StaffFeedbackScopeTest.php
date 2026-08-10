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

function staffScopeSetup(): array
{
    $service = Service::factory()->create(['is_active' => true]);
    $staffA = Staff::factory()->create(['is_active' => true]);
    $staffB = Staff::factory()->create(['is_active' => true]);
    $staffA->services()->attach($service->id);
    $staffB->services()->attach($service->id);

    $userA = User::factory()->create();
    $userA->assignRole(RoleName::STAFF->value);
    $staffA->update(['user_id' => $userA->id]);

    $visitA = Visit::factory()->create([
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffA->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);
    $visitB = Visit::factory()->create([
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staffB->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Completed', 'completed_at' => now(),
    ]);

    $feedbackA = Feedback::factory()->create(['visit_id' => $visitA->id, 'rating' => 5, 'comment' => 'A']);
    $feedbackB = Feedback::factory()->create(['visit_id' => $visitB->id, 'rating' => 4, 'comment' => 'B']);

    return [$userA, $staffB, $feedbackA, $feedbackB];
}

test('staff sees only feedback for their own visits in the list', function () {
    [$userA, , $feedbackA, $feedbackB] = staffScopeSetup();

    $response = $this->actingAs($userA)->get(route('feedback.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('feedback/index')
        ->has('feedback.data', 1)
        ->where('feedback.data.0.id', $feedbackA->id));
    $this->assertNotContains($feedbackB->id, $response->viewData('page')['props']['feedback']['data'] ?? []);
});

test('staff cannot view feedback belonging to another staff visit', function () {
    [$userA, , , $feedbackB] = staffScopeSetup();

    $this->actingAs($userA)->get(route('feedback.show', $feedbackB))->assertForbidden();
});

test('staff can view feedback belonging to their own visit', function () {
    [$userA, , $feedbackA] = staffScopeSetup();

    $this->actingAs($userA)->get(route('feedback.show', $feedbackA))->assertOk();
});

test('staff without linked profile cannot view any feedback', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    [, , $feedbackA] = staffScopeSetup();

    $this->actingAs($user)->get(route('feedback.show', $feedbackA))->assertForbidden();
});

test('administrator retains global feedback access', function () {
    [, , $feedbackA, $feedbackB] = staffScopeSetup();
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $response = $this->actingAs($admin)->get(route('feedback.index'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->has('feedback.data', 2));

    $this->actingAs($admin)->get(route('feedback.show', $feedbackB))->assertOk();
});

test('feedback index search cannot bypass staff scope', function () {
    [$userA, , $feedbackA, $feedbackB] = staffScopeSetup();
    $feedbackA->update(['comment' => 'UNIQUE_OWN_FB']);
    $feedbackB->update(['comment' => 'UNIQUE_OTHER_FB']);

    // Searching for staff B's feedback comment returns nothing.
    $other = $this->actingAs($userA)->get(route('feedback.index', ['search' => 'UNIQUE_OTHER_FB']));
    $other->assertOk();
    $other->assertInertia(fn (Assert $page) => $page->has('feedback.data', 0));
    $this->assertNotContains($feedbackB->id, $other->viewData('page')['props']['feedback']['data'] ?? []);

    // Own comment still resolves within scope.
    $own = $this->actingAs($userA)->get(route('feedback.index', ['search' => 'UNIQUE_OWN_FB']));
    $own->assertInertia(fn (Assert $page) => $page->has('feedback.data', 1)->where('feedback.data.0.id', $feedbackA->id));
});

test('staff without linked profile gets an empty feedback list', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    [, , $feedbackA, $feedbackB] = staffScopeSetup();

    $response = $this->actingAs($user)->get(route('feedback.index'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->has('feedback.data', 0));
    $this->assertNotContains($feedbackB->id, $response->viewData('page')['props']['feedback']['data'] ?? []);
});
