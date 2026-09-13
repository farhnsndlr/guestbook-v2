<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

function feedbackForService(Service $service, string $comment, bool $appointment = false, ?Staff $staff = null): Feedback
{
    $staff ??= Staff::factory()->create();

    if ($appointment) {
        return Feedback::factory()->for(Appointment::factory()->create([
            'service_id' => $service->id,
            'staff_id' => $staff->id,
        ]))->create(['visit_id' => null, 'comment' => $comment]);
    }

    return Feedback::factory()->for(Visit::factory()->create([
        'service_id' => $service->id,
        'staff_id' => $staff->id,
    ]))->create(['comment' => $comment]);
}

test('administrator filters visit and appointment feedback by service with search', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $serviceA = Service::factory()->create(['name' => 'Layanan A']);
    $serviceB = Service::factory()->create(['name' => 'Layanan B']);
    $visitFeedback = feedbackForService($serviceA, 'Farhan walk in');
    $appointmentFeedback = feedbackForService($serviceA, 'Farhan appointment', true);
    feedbackForService($serviceB, 'Farhan other');
    feedbackForService($serviceA, 'Different visitor');

    $this->actingAs($admin)->get(route('feedback.redirect', [
        'service_id' => $serviceA->id,
        'search' => 'Farhan',
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('feedback.data', 2)
        ->where('feedback.data.0.id', fn (string $id) => in_array($id, [$visitFeedback->id, $appointmentFeedback->id], true))
        ->where('filters.service_id', $serviceA->id)
        ->has('serviceOptions', 2));

    $this->actingAs($admin)->get(route('feedback.redirect'))
        ->assertInertia(fn (Assert $page) => $page->has('feedback.data', 4)->where('filters.service_id', ''));
});

test('service filter persists through pagination', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $service = Service::factory()->create();

    foreach (range(1, 11) as $index) {
        feedbackForService($service, "Feedback {$index}");
    }

    $this->actingAs($admin)->get(route('feedback.redirect', ['service_id' => $service->id, 'page' => 2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('feedback.data', 1)
            ->where('feedback.current_page', 2)
            ->where('feedback.links.0.url', fn (?string $url) => $url === null || str_contains($url, 'service_id=')));
});

test('invalid service id is rejected safely', function (string $serviceId) {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);

    $this->actingAs($admin)->get(route('feedback.redirect', ['service_id' => $serviceId]))
        ->assertSessionHasErrors('service_id');
})->with(['not-a-uuid', '00000000-0000-4000-8000-000000000000']);

test('service filter cannot bypass staff scope and front office keeps global read scope', function () {
    $service = Service::factory()->create();
    $staffA = Staff::factory()->create();
    $staffB = Staff::factory()->create();
    $own = feedbackForService($service, 'Own', false, $staffA);
    $other = feedbackForService($service, 'Other', true, $staffB);
    $staffUser = User::factory()->create();
    $staffUser->staff()->save($staffA);
    $staffUser->assignRole(RoleName::STAFF);
    $frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE);

    $this->actingAs($staffUser)->get(route('feedback.redirect', ['service_id' => $service->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('feedback.data', 1)
            ->where('feedback.data.0.id', $own->id));

    $this->actingAs($frontOffice)->get(route('feedback.redirect', ['service_id' => $service->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('feedback.data', 2)
            ->where('feedback.data', fn ($data) => collect($data)->pluck('id')->contains($other->id)));
});
