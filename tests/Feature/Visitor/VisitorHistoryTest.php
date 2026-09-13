<?php

namespace Tests\Feature\Visitor;

use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    app()[PermissionRegistrar::class]->forgetCachedPermissions();
    Permission::firstOrCreate(['name' => 'visitors.view']);
    Permission::firstOrCreate(['name' => 'visitors.edit']);
    Permission::firstOrCreate(['name' => 'visitors.delete']);
    Permission::firstOrCreate(['name' => 'visitors.create']);
});

test('admin can view visitor detail with history props', function () {
    $admin = User::factory()->create();
    $role = Role::create(['name' => 'Admin']);
    $role->givePermissionTo(['visitors.view', 'visitors.edit', 'visitors.delete']);
    $admin->assignRole('Admin');

    $visitor = Visitor::factory()->create();

    $response = $this->actingAs($admin)->get("/visitors/{$visitor->id}");

    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->component('visitors/show')
        ->has('appointments')
        ->has('visits')
        ->has('feedback')
        ->has('visitor.identification_type')
        ->has('visitor.identification_number')
        ->has('visitor.institution_name')
    );
});

test('visitor detail contains appointment history limited to 5', function () {
    $admin = User::factory()->create();
    $role = Role::firstOrCreate(['name' => 'Admin']);
    $role->givePermissionTo(['visitors.view', 'visitors.edit', 'visitors.delete']);
    $admin->assignRole('Admin');

    $visitor = Visitor::factory()->create();
    $staff = Staff::factory()->create();
    $service = Service::factory()->create();

    Appointment::factory()->count(6)->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);

    $response = $this->actingAs($admin)->get("/visitors/{$visitor->id}");

    $response->assertInertia(fn ($page) => $page
        ->has('appointments.data', 5)
        ->where('appointments.per_page', 5)
        ->where('appointments.total', 6)
        ->where('summary.appointments', 6)
    );
});

test('visitor detail contains visit history limited to 5', function () {
    $admin = User::factory()->create();
    $role = Role::firstOrCreate(['name' => 'Admin']);
    $role->givePermissionTo(['visitors.view', 'visitors.edit', 'visitors.delete']);
    $admin->assignRole('Admin');

    $visitor = Visitor::factory()->create();
    $staff = Staff::factory()->create();
    $service = Service::factory()->create();

    Visit::factory()->count(6)->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);

    $response = $this->actingAs($admin)->get("/visitors/{$visitor->id}");

    $response->assertInertia(fn ($page) => $page
        ->has('visits.data', 5)
        ->where('visits.per_page', 5)
        ->where('visits.total', 6)
        ->where('summary.visits', 6)
    );
});

test('visitor detail contains feedback history limited to 5', function () {
    $admin = User::factory()->create();
    $role = Role::firstOrCreate(['name' => 'Admin']);
    $role->givePermissionTo(['visitors.view', 'visitors.edit', 'visitors.delete']);
    $admin->assignRole('Admin');

    $visitor = Visitor::factory()->create();
    $staff = Staff::factory()->create();
    $service = Service::factory()->create();

    $visits = Visit::factory()->count(6)->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);

    foreach ($visits as $visit) {
        Feedback::factory()->create([
            'visit_id' => $visit->id,
        ]);
    }

    $response = $this->actingAs($admin)->get("/visitors/{$visitor->id}");

    $response->assertInertia(fn ($page) => $page
        ->has('feedback.data', 5)
        ->where('feedback.per_page', 5)
        ->where('feedback.total', 6)
        ->where('summary.feedback', 6)
    );
});

test('appointment history is scoped to the requested visitor', function () {
    $admin = User::factory()->create();
    $role = Role::firstOrCreate(['name' => 'Admin']);
    $role->givePermissionTo(['visitors.view', 'visitors.edit', 'visitors.delete']);
    $admin->assignRole('Admin');

    $visitor1 = Visitor::factory()->create();
    $visitor2 = Visitor::factory()->create();
    $staff = Staff::factory()->create();
    $service = Service::factory()->create();

    Appointment::factory()->create([
        'visitor_id' => $visitor1->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);

    Appointment::factory()->create([
        'visitor_id' => $visitor2->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);

    $response = $this->actingAs($admin)->get("/visitors/{$visitor1->id}");

    $response->assertInertia(fn ($page) => $page
        ->has('appointments.data', 1)
        ->where('appointments.data.0.visitor_id', $visitor1->id)
    );
});

test('visit history is scoped to the requested visitor', function () {
    $admin = User::factory()->create();
    $role = Role::firstOrCreate(['name' => 'Admin']);
    $role->givePermissionTo(['visitors.view', 'visitors.edit', 'visitors.delete']);
    $admin->assignRole('Admin');

    $visitor1 = Visitor::factory()->create();
    $visitor2 = Visitor::factory()->create();
    $staff = Staff::factory()->create();
    $service = Service::factory()->create();

    Visit::factory()->create([
        'visitor_id' => $visitor1->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);

    Visit::factory()->create([
        'visitor_id' => $visitor2->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);

    $response = $this->actingAs($admin)->get("/visitors/{$visitor1->id}");

    $response->assertInertia(fn ($page) => $page
        ->has('visits.data', 1)
        ->where('visits.data.0.visitor_id', $visitor1->id)
    );
});

test('feedback history is scoped through visit to the requested visitor', function () {
    $admin = User::factory()->create();
    $role = Role::firstOrCreate(['name' => 'Admin']);
    $role->givePermissionTo(['visitors.view', 'visitors.edit', 'visitors.delete']);
    $admin->assignRole('Admin');

    $visitor1 = Visitor::factory()->create();
    $visitor2 = Visitor::factory()->create();
    $staff = Staff::factory()->create();
    $service = Service::factory()->create();

    $visit1 = Visit::factory()->create([
        'visitor_id' => $visitor1->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);

    $visit2 = Visit::factory()->create([
        'visitor_id' => $visitor2->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);

    Feedback::factory()->create(['visit_id' => $visit1->id]);
    Feedback::factory()->create(['visit_id' => $visit2->id]);

    $response = $this->actingAs($admin)->get("/visitors/{$visitor1->id}");

    $response->assertInertia(fn ($page) => $page
        ->has('feedback.data', 1)
        ->where('feedback.data.0.visit_id', $visit1->id)
    );
});

test('registered visitor receives 403 for admin visitor detail', function () {
    $visitor = Visitor::factory()->create();

    // Create a regular user who is not an admin
    $regularUser = User::factory()->create();

    $response = $this->actingAs($regularUser)->get("/visitors/{$visitor->id}");

    $response->assertStatus(403);
});
