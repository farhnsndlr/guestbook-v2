<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\User;
use App\Models\Visit;
use App\Services\RbacService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

test('history accepts immutable custom range for visits and appointments', function () {
    CarbonImmutable::setTestNow('2026-09-10 12:00:00 Asia/Jakarta');
    $user = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);

    Visit::factory()->walkIn()->create(['queue_date' => '2026-09-08']);
    Visit::factory()->walkIn()->create(['queue_date' => '2026-09-07']);
    Appointment::factory()->create(['scheduled_at' => '2026-09-09 03:00:00']);
    Appointment::factory()->create(['scheduled_at' => '2026-09-10 03:00:00']);

    $filters = [
        'period' => 'custom',
        'start_date' => '2026-09-08',
        'end_date' => '2026-09-09',
    ];

    $this->actingAs($user)->get(route('history.index', $filters))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('history/index')
            ->where('summary.total', 2)
            ->where('summary.visits', 1)
            ->where('summary.appointments', 1)
            ->has('history.data', 2));
});

test('history custom range honors inclusive start and end dates', function (string $type, string $dateColumn) {
    $user = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);

    $factory = $type === 'visit' ? Visit::factory()->walkIn() : Appointment::factory();
    $factory->create([$dateColumn => $type === 'visit' ? '2026-09-08' : '2026-09-08 03:00:00']);
    $factory->create([$dateColumn => $type === 'visit' ? '2026-09-09' : '2026-09-09 03:00:00']);
    $factory->create([$dateColumn => $type === 'visit' ? '2026-09-10' : '2026-09-10 03:00:00']);

    $this->actingAs($user)->get(route('history.index', [
        'type' => $type,
        'period' => 'custom',
        'start_date' => '2026-09-08',
        'end_date' => '2026-09-09',
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary.total', 2)
        ->where("summary.{$type}s", 2)
        ->has('history.data', 2));
})->with([
    'visit' => ['visit', 'queue_date'],
    'appointment' => ['appointment', 'scheduled_at'],
]);
