<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Services\RbacService;
use Carbon\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

function queueIndexVisit(Staff $staff, int $number, string $status = 'Waiting', string $date = '2026-09-05', string $type = 'walk_in'): Visit
{
    return Visit::factory()->create([
        'staff_id' => $staff->id,
        'queue_date' => $date,
        'queue_type' => $type,
        'queue_number' => $number,
        'visit_status' => $status,
        'arrived_at' => Carbon::parse("{$date} 08:00", config('app.timezone'))->utc(),
    ]);
}

function queueIndexAdmin(): User
{
    return User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
}

test('default queue includes all statuses for selected date with complete statistics', function () {
    $staff = Staff::factory()->create();
    $inService = queueIndexVisit($staff, 3, 'In Service');
    $waiting = queueIndexVisit($staff, 2);
    $completed = queueIndexVisit($staff, 1, 'Completed');
    $appointment = Appointment::factory()->create(['staff_id' => $staff->id, 'scheduled_at' => '2026-09-05 10:00:00', 'status' => 'Cancelled']);
    queueIndexVisit($staff, 1, date: '2026-09-06');

    $this->actingAs(queueIndexAdmin())->get(route('queues.index', ['date' => '2026-09-05']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total', 4)
            ->where('summary.waiting', 1)
            ->where('summary.in_service', 1)
            ->where('summary.completed', 1)
            ->where('summary.cancelled', 1)
            ->has('queues.data', 4)
            ->where('queues.data.0.id', $inService->id)
            ->where('queues.data.1.id', $waiting->id)
            ->where('queues.data.2.id', $completed->id)
            ->where('queues.data.3.id', $appointment->id)
            ->where('queues.data.3.is_terminal', true)
            ->where('queues.data.3.detail_url', route('appointments.show', $appointment)));
});

test('appointment visit appears once and uses stable queue number', function () {
    $staff = Staff::factory()->create();
    $appointment = Appointment::factory()->create(['staff_id' => $staff->id, 'scheduled_at' => '2026-09-05 10:00:00']);
    $visit = queueIndexVisit($staff, 101, 'Completed', type: 'appointment');
    $visit->update(['appointment_id' => $appointment->id]);

    $this->actingAs(queueIndexAdmin())->get(route('queues.index', ['date' => '2026-09-05']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total', 1)
            ->has('queues.data', 1)
            ->where('queues.data.0.number', 'B-101'));
});

test('pagination preserves every scoped queue record and statistics use full dataset', function () {
    $staff = Staff::factory()->create();
    $service = Service::factory()->create(['code' => 'QUEUE-PAGINATION', 'queue_prefix' => 'QP']);
    foreach (range(1, 15) as $number) {
        Visit::factory()->create([
            'service_id' => $service->id,
            'staff_id' => $staff->id,
            'queue_date' => '2026-09-05',
            'queue_type' => 'walk_in',
            'queue_number' => $number,
            'visit_status' => $number > 10 ? 'Completed' : 'Waiting',
            'arrived_at' => Carbon::parse('2026-09-05 08:00', config('app.timezone'))->utc(),
        ]);
    }

    $response = $this->actingAs(queueIndexAdmin())->get(route('queues.index', ['date' => '2026-09-05', 'page' => 2]));
    $response->assertInertia(fn (Assert $page) => $page
        ->where('queues.total', 15)
        ->where('queues.current_page', 2)
        ->has('queues.data', 5)
        ->where('summary.total', 15)
        ->where('summary.waiting', 10)
        ->where('summary.completed', 5));
});

test('staff sees only directly assigned active and terminal activity', function () {
    $owner = Staff::factory()->create();
    $other = Staff::factory()->create();
    $user = User::factory()->create()->assignRole(RoleName::STAFF->value);
    $owner->update(['user_id' => $user->id]);
    queueIndexVisit($owner, 1);
    $completed = queueIndexVisit($owner, 2, 'Completed');
    queueIndexVisit($other, 3);

    $this->actingAs($user)->get(route('queues.index', ['date' => '2026-09-05']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total', 2)
            ->has('queues.data', 2)
            ->where('queues.data.1.id', $completed->id)
            ->where('can_filter_staff', false));
});

test('terminal service actions remain rejected while detail stays accessible', function () {
    $visit = queueIndexVisit(Staff::factory()->create(), 1, 'Completed');
    $admin = queueIndexAdmin();

    $this->actingAs($admin)->get(route('visits.show', $visit))->assertOk();
    $this->actingAs($admin)->post(route('visits.start-service', $visit))->assertRedirect();
    expect($visit->fresh()->visit_status)->toBe('Completed');
});

test('default date follows application timezone boundary', function () {
    config(['app.timezone' => 'Asia/Jakarta']);
    Carbon::setTestNow(Carbon::parse('2026-09-05 17:30:00', 'UTC'));
    $visit = queueIndexVisit(Staff::factory()->create(), 1, date: '2026-09-06');

    $this->actingAs(queueIndexAdmin())->get(route('queues.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.date', '2026-09-06')
            ->where('queues.data.0.id', $visit->id));
});
