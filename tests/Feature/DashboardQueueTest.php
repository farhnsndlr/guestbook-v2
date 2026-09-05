<?php

use App\Enums\RoleName;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

function queueVisit(?string $staffId, int $number, string $date = '2026-09-05'): Visit
{
    return Visit::factory()->walkIn()->create([
        'staff_id' => $staffId,
        'queue_date' => $date,
        'queue_type' => 'walk_in',
        'queue_number' => $number,
        'arrived_at' => "{$date} 03:00:00",
    ]);
}

test('administrator and front office see global active date queue ordered and limited', function (string $role) {
    $staff = Staff::factory()->create();
    foreach ([6, 2, 5, 1, 4, 3] as $number) {
        queueVisit($staff->id, $number);
    }
    queueVisit(null, 7);
    queueVisit($staff->id, 1, '2026-09-06');
    Visit::factory()->walkIn()->create(['staff_id' => $staff->id, 'queue_date' => null, 'queue_number' => null]);

    $user = User::factory()->create()->assignRole($role);
    $this->actingAs($user)->get(route('dashboard', ['date' => '2026-09-05']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('queue.total', 7)
            ->has('queue.items', 5)
            ->where('queue.items.0.queue_code', 'A-01')
            ->where('queue.items.4.queue_code', 'A-05'));
})->with([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);

test('employee queue is isolated without renumbering and excludes unassigned visits', function () {
    $employee = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $ownStaff = Staff::factory()->create(['user_id' => $employee->id]);
    $otherStaff = Staff::factory()->create();
    queueVisit($ownStaff->id, 1);
    queueVisit($otherStaff->id, 2);
    queueVisit(null, 3);
    queueVisit($ownStaff->id, 4);

    $this->actingAs($employee)->get(route('dashboard', ['date' => '2026-09-05']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('queue.total', 2)
            ->has('queue.items', 2)
            ->where('queue.items.0.queue_code', 'A-01')
            ->where('queue.items.1.queue_code', 'A-04'));
});

test('employee without staff profile receives empty queue and ownership parameters are rejected', function () {
    $employee = User::factory()->create()->assignRole(RoleName::STAFF->value);
    queueVisit(Staff::factory()->create()->id, 1);

    $this->actingAs($employee)->get(route('dashboard', ['date' => '2026-09-05']))
        ->assertInertia(fn (Assert $page) => $page->where('queue.total', 0)->has('queue.items', 0));

    $this->get(route('dashboard', ['date' => '2026-09-05', 'employee_id' => Staff::factory()->create()->id]))
        ->assertSessionHasErrors('employee_id');
});
