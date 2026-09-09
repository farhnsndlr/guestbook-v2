<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\AppointmentWorkflowService;
use App\Services\RbacService;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

function calStaffUser(string $name): array
{
    $user = User::factory()->create(['name' => $name]);
    $user->assignRole(RoleName::STAFF->value);

    $staff = Staff::factory()->create([
        'user_id' => $user->id,
        'name' => $name,
        'is_active' => true,
    ]);

    return [$user, $staff];
}

function calService(): Service
{
    return Service::factory()->create(['is_active' => true]);
}

function calAppointment(Staff $staff, Service $service, array $overrides = []): Appointment
{
    $visitor = Visitor::factory()->create();

    return Appointment::factory()->create(array_merge([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->startOfMonth()->addDays(5)->setTime(9, 0),
        'status' => 'Pending',
    ], $overrides));
}

function calVisit(Staff $staff, Service $service, array $overrides = []): Visit
{
    $visitor = Visitor::factory()->create();

    return Visit::factory()->walkIn()->create(array_merge([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_status' => 'Created',
        'arrived_at' => now()->startOfMonth()->addDays(5)->setTime(13, 30),
        'queue_date' => now()->startOfMonth()->addDays(5)->toDateString(),
    ], $overrides));
}

function calEvents(array $response): array
{
    return $response['events'];
}

test('staff hanya melihat event appointment dan visit miliknya sendiri', function () {
    [$userA, $staffA] = calStaffUser('Staff A');
    [$userB, $staffB] = calStaffUser('Staff B');
    $serviceA = calService();
    $serviceB = calService();
    $staffA->services()->attach($serviceA->id);
    $staffB->services()->attach($serviceB->id);

    $myApt = calAppointment($staffA, $serviceA);
    $myVisit = calVisit($staffA, $serviceA);
    $otherApt = calAppointment($staffB, $serviceB);
    $otherVisit = calVisit($staffB, $serviceB);

    $month = now()->format('Y-m');

    $this->actingAs($userA)
        ->getJson(route('dashboard.calendar', ['month' => $month]))
        ->assertOk()
        ->assertJsonPath('month', $month);

    $events = calEvents($this->actingAs($userA)
        ->getJson(route('dashboard.calendar', ['month' => $month]))->json());
    $ids = collect($events)->pluck('id')->all();

    expect($ids)->toContain($myApt->id)
        ->toContain($myVisit->id)
        ->not->toContain($otherApt->id)
        ->not->toContain($otherVisit->id);
});

test('appointment rejected dan cancelled tidak muncul sebagai event aktif', function () {
    [$user, $staff] = calStaffUser('Staff Tujuan');
    $service = calService();
    $staff->services()->attach($service->id);

    $pending = calAppointment($staff, $service);
    $rejected = calAppointment($staff, $service, ['status' => 'Rejected']);
    $cancelled = calAppointment($staff, $service, ['status' => 'Cancelled']);
    $noShow = calAppointment($staff, $service, ['status' => 'No Show']);

    $events = calEvents($this->actingAs($user)
        ->getJson(route('dashboard.calendar'))->json());
    $ids = collect($events)->pluck('id')->all();

    expect($ids)->toContain($pending->id)
        ->not->toContain($rejected->id)
        ->not->toContain($cancelled->id)
        ->not->toContain($noShow->id);
});

test('kalender menandai aktivitas visit termasuk yang selesai', function () {
    [$user, $staff] = calStaffUser('Staff Tujuan');
    $service = calService();
    $staff->services()->attach($service->id);

    $active = calVisit($staff, $service);
    $completed = calVisit($staff, $service, ['visit_status' => 'Completed']);

    $events = calEvents($this->actingAs($user)
        ->getJson(route('dashboard.calendar'))->json());
    $ids = collect($events)->pluck('id')->all();

    expect($ids)->toContain($active->id)
        ->toContain($completed->id);
});

test('appointment yang dijadwalkan ulang muncul pada tanggal baru saja', function () {
    [$user, $staff] = calStaffUser('Staff Tujuan');
    $service = calService();
    $staff->services()->attach($service->id);

    $oldDate = now()->startOfMonth()->addDays(2)->setTime(9, 0);
    $newDate = now()->startOfMonth()->addDays(20)->setTime(14, 0);

    $appointment = calAppointment($staff, $service, ['scheduled_at' => $oldDate]);

    app(AppointmentWorkflowService::class)
        ->reschedule($appointment, $newDate->format('Y-m-d\TH:i'), actor: $user);

    $events = calEvents($this->actingAs($user)
        ->getJson(route('dashboard.calendar'))->json());

    $apptEvents = collect($events)->where('id', $appointment->id)->values();
    expect($apptEvents->count())->toBe(1)
        ->and($apptEvents->first()['date'])->toBe($newDate->format('Y-m-d'))
        ->and($apptEvents->first()['date'])->not->toBe($oldDate->format('Y-m-d'));
});

test('beberapa pertemuan pada hari yang sama semuanya dikembalikan', function () {
    [$user, $staff] = calStaffUser('Staff Tujuan');
    $service = calService();
    $staff->services()->attach($service->id);

    $day = now()->startOfMonth()->addDays(7)->setTime(9, 0);
    $apt1 = calAppointment($staff, $service, ['scheduled_at' => $day]);
    $apt2 = calAppointment($staff, $service, ['scheduled_at' => $day->copy()->setTime(11, 0)]);

    $events = calEvents($this->actingAs($user)
        ->getJson(route('dashboard.calendar'))->json());

    $dayEvents = collect($events)->where('date', $day->format('Y-m-d'))->values();
    expect($dayEvents->count())->toBe(2)
        ->and($dayEvents->pluck('id')->all())->toContain($apt1->id)
        ->toContain($apt2->id);
});

test('event pada hari yang sama diurutkan berdasarkan waktu ascending', function () {
    [$user, $staff] = calStaffUser('Staff Tujuan');
    $service = calService();
    $staff->services()->attach($service->id);

    $day = now()->startOfMonth()->addDays(7);
    calAppointment($staff, $service, ['scheduled_at' => $day->copy()->setTime(14, 0)]);
    calAppointment($staff, $service, ['scheduled_at' => $day->copy()->setTime(9, 0)]);

    $events = calEvents($this->actingAs($user)
        ->getJson(route('dashboard.calendar'))->json());

    $dayEvents = collect($events)->where('date', $day->format('Y-m-d'))->values();
    $times = $dayEvents->pluck('time')->all();
    expect($times)->toBe(['09:00', '14:00']);
});

test('parameter month membatasi range bulan dan bulan kosong mengembalikan events kosong', function () {
    [$user, $staff] = calStaffUser('Staff Tujuan');
    $service = calService();
    $staff->services()->attach($service->id);

    $targetMonth = now()->addMonths(3)->format('Y-m');
    $dateInTarget = now()->addMonths(3)->startOfMonth()->addDays(3)->setTime(9, 0);
    calAppointment($staff, $service, ['scheduled_at' => $dateInTarget]);
    calAppointment($staff, $service, ['scheduled_at' => now()->startOfMonth()->setTime(9, 0)]);

    $emptyMonth = now()->addMonths(6)->format('Y-m');

    $inTarget = $this->actingAs($user)
        ->getJson(route('dashboard.calendar', ['month' => $targetMonth]))
        ->assertOk()
        ->json();

    expect($inTarget['events'])->toHaveCount(1)
        ->and($inTarget['events'][0]['date'])->toBe($dateInTarget->format('Y-m-d'));

    $empty = $this->actingAs($user)
        ->getJson(route('dashboard.calendar', ['month' => $emptyMonth]))
        ->assertOk()
        ->assertJsonPath('month', $emptyMonth)
        ->json();

    expect($empty['events'])->toBe([]);
});

test('kontrak event hanya berisi field yang dibutuhkan, tanpa data sensitif', function () {
    [$user, $staff] = calStaffUser('Staff Tujuan');
    $service = calService();
    $staff->services()->attach($service->id);

    calAppointment($staff, $service);

    $events = calEvents($this->actingAs($user)
        ->getJson(route('dashboard.calendar'))->json());

    $event = $events[0];
    expect(array_keys($event))->toBe(['id', 'type', 'date', 'time', 'title', 'service', 'status', 'url'])
        ->and($event)->not->toHaveKeys(['visitor_id', 'staff_id', 'identification_number', 'NIK', 'password']);
});

test('registered visitor tidak mendapatkan calendar staff', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->getJson(route('dashboard.calendar'))
        ->assertForbidden();
});

test('user tanpa role tidak mendapatkan calendar staff', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson(route('dashboard.calendar'))
        ->assertForbidden();
});

test('pengguna belum login tidak mendapat calendar', function () {
    $this->getJson(route('dashboard.calendar'))
        ->assertStatus(401);
});
