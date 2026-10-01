<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Services\RbacService;
use Carbon\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

function queueVisit(?string $staffId, int $number, string $date = '2026-09-05', string $status = 'Waiting', string $queueType = 'walk_in'): Visit
{
    return Visit::factory()->walkIn()->create([
        'staff_id' => $staffId,
        'queue_date' => $date,
        'queue_type' => $queueType,
        'queue_number' => $number,
        'visit_status' => $status,
        'arrived_at' => "{$date} 03:00:00",
        'completed_at' => $status === 'Completed' ? "{$date} 04:00:00" : null,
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
            ->has('queue.items', 7)
            ->where('queue.items.0.identifier', 'A-01')
            ->where('queue.items.6.identifier', 'A-07'));
})->with([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);

test('queue uses lifecycle status and operational ordering without renumbering', function () {
    $user = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    $staff = Staff::factory()->create();
    $completed = queueVisit($staff->id, 1, status: 'Completed');
    $walkInWaiting = queueVisit($staff->id, 2);
    $laterWaiting = queueVisit($staff->id, 7, queueType: 'appointment');
    $inService = queueVisit($staff->id, 4, status: 'In Service');

    $this->actingAs($user)->get(route('dashboard', ['visit_date' => '2026-09-05']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('queue.items.0.id', $inService->id)
            ->where('queue.items.0.status', 'In Service')
            ->where('queue.items.0.identifier', 'A-04')
            ->where('queue.items.1.id', $walkInWaiting->id)
            ->where('queue.items.1.status', 'Waiting')
            ->where('queue.items.1.identifier', 'A-02')
            ->where('queue.items.2.id', $laterWaiting->id)
            ->where('queue.items.2.status', 'Waiting')
            ->where('queue.items.2.identifier', 'B-07')
            ->where('queue.items.3.id', $completed->id)
            ->where('queue.items.3.status', 'Completed')
            ->where('queue.items.3.identifier', 'A-01'));
});

test('queue follows the single selected dashboard date across all lifecycle statuses', function () {
    $user = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    $staff = Staff::factory()->create();
    queueVisit($staff->id, 1, '2026-09-05', 'Completed');
    $waiting = queueVisit($staff->id, 2, '2026-09-06');
    $completed = queueVisit($staff->id, 3, '2026-09-06', 'Completed');

    $this->actingAs($user)->get(route('dashboard', ['date' => '2026-09-06']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('queue.total', 2)
            ->where('queue.items.0.id', $waiting->id)
            ->where('queue.items.1.id', $completed->id));
});

test('queue combines visits and appointments with canonical detail identifiers', function () {
    $user = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    $staff = Staff::factory()->create();
    $visit = queueVisit($staff->id, 1);
    $appointment = Appointment::factory()->create([
        'staff_id' => $staff->id,
        'scheduled_at' => '2026-09-05 05:00:00',
        'status' => 'Approved',
    ]);

    $this->actingAs($user)->get(route('dashboard', ['date' => '2026-09-05']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('queue.total', 2)
            ->where('queue.items.0.id', $visit->id)
            ->where('queue.items.0.type', 'visit')
            ->where('queue.items.1.id', $appointment->id)
            ->where('queue.items.1.type', 'appointment')
            ->where('queue.items.1.identifier', 'JT-'.strtoupper(substr($appointment->id, 0, 8))));
});

test('queue payload contains only display fields and visit identifier', function () {
    $user = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    $visit = queueVisit(Staff::factory()->create()->id, 1);

    $this->actingAs($user)->get(route('dashboard', ['date' => '2026-09-05']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('queue.items.0.id', $visit->id)
            ->has('queue.items.0', 9)
            ->where('queue.items.0.availability_warning', null)
            ->missing('queue.items.0.email')
            ->missing('queue.items.0.phone')
            ->missing('queue.items.0.address'));
});

test('queue detail follows visit policy and opening it does not change visit lifecycle', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    $employee = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $ownStaff = Staff::factory()->create(['user_id' => $employee->id]);
    $otherEmployee = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $otherStaff = Staff::factory()->create(['user_id' => $otherEmployee->id]);
    $visit = queueVisit($ownStaff->id, 1);
    $otherVisit = queueVisit($otherStaff->id, 2);
    $original = $visit->only(['visit_status', 'queue_number', 'queue_type', 'staff_id']);
    $originalQueueDate = $visit->queue_date?->toDateString();
    $originalArrivedAt = $visit->arrived_at?->toISOString();

    $this->actingAs($admin)->get(route('visits.show', $visit))->assertOk();
    $this->actingAs($frontOffice)->get(route('visits.show', $visit))->assertOk();
    $this->actingAs($employee)->get(route('visits.show', $visit))->assertOk();
    $this->actingAs($employee)->get(route('visits.show', $otherVisit))->assertForbidden();

    $visit->refresh();
    expect($visit->only(array_keys($original)))->toBe($original)
        ->and($visit->queue_date?->toDateString())->toBe($originalQueueDate)
        ->and($visit->arrived_at?->toISOString())->toBe($originalArrivedAt);
});

test('staff without profile cannot open another staff visit', function () {
    $employee = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $visit = queueVisit(Staff::factory()->create()->id, 1);

    $this->actingAs($employee)->get(route('visits.show', $visit))->assertForbidden();
});

test('walk-in visit filter defaults to Jakarta today and uses selected queue date in database', function () {
    Carbon::setTestNow('2026-09-06 00:30:00 Asia/Jakarta');
    $frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    $staff = Staff::factory()->create();
    $today = queueVisit($staff->id, 1, '2026-09-06');
    queueVisit($staff->id, 2, '2026-09-05');
    queueVisit($staff->id, 3, '2026-09-07');
    $appointment = Appointment::factory()->create(['staff_id' => $staff->id, 'scheduled_at' => '2026-09-06 10:00:00']);
    Visit::factory()->create([
        'staff_id' => $staff->id,
        'appointment_id' => $appointment->id,
        'queue_type' => 'appointment',
        'queue_date' => '2026-09-06',
        'queue_number' => 4,
    ]);
    Visit::factory()->create([
        'staff_id' => $staff->id,
        'queue_type' => null,
        'queue_date' => null,
        'queue_number' => null,
        'arrived_at' => '2026-09-04 03:00:00',
    ]);

    $this->actingAs($frontOffice)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activeDate', '2026-09-06')
            ->has('latestVisits', 1)
            ->where('latestVisits.0.id', $today->id));

    $this->get(route('dashboard', ['date' => '2026-09-05']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activeDate', '2026-09-05')
            ->has('latestVisits', 1));
});

test('walk-in date filter preserves staff ownership and empty staff scope', function () {
    $employee = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $ownStaff = Staff::factory()->create(['user_id' => $employee->id]);
    $otherStaff = Staff::factory()->create();
    $ownVisit = queueVisit($ownStaff->id, 1);
    queueVisit($otherStaff->id, 2);

    $this->actingAs($employee)->get(route('dashboard', ['visit_date' => '2026-09-05']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('latestVisits', 1)
            ->where('latestVisits.0.id', $ownVisit->id));

    $unlinked = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $this->actingAs($unlinked)->get(route('dashboard', ['visit_date' => '2026-09-05']))
        ->assertInertia(fn (Assert $page) => $page->has('latestVisits', 0));
});

test('invalid visit date is rejected safely', function (string $date) {
    $user = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);

    $this->actingAs($user)->get(route('dashboard', ['visit_date' => $date]))
        ->assertSessionHasErrors('visit_date');
})->with(['abc', '2026-99-99']);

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
            ->where('queue.items.0.identifier', 'A-01')
            ->where('queue.items.1.identifier', 'A-04'));
});

test('employee without staff profile receives empty queue and ownership parameters are rejected', function () {
    $employee = User::factory()->create()->assignRole(RoleName::STAFF->value);
    queueVisit(Staff::factory()->create()->id, 1);

    $this->actingAs($employee)->get(route('dashboard', ['date' => '2026-09-05']))
        ->assertInertia(fn (Assert $page) => $page->where('queue.total', 0)->has('queue.items', 0));

    $this->get(route('dashboard', ['date' => '2026-09-05', 'employee_id' => Staff::factory()->create()->id]))
        ->assertSessionHasErrors('employee_id');
});
