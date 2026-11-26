<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

afterEach(fn () => CarbonImmutable::setTestNow());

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

test('history paginates filtered results by five without gaps or duplicates', function (int $count) {
    $user = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create();

    $visits = Visit::factory()->walkIn()->count($count)->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
    ]);

    $firstPage = $this->actingAs($user)->get(route('history.index', [
        'type' => 'visit',
        'service_id' => $service->id,
        'sort_direction' => 'asc',
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary.total', $count)
        ->where('history.total', $count)
        ->where('history.per_page', 5)
        ->where('history.current_page', 1)
        ->has('history.data', min($count, 5)));

    if ($count <= 5) {
        return;
    }

    $secondPage = $this->actingAs($user)->get(route('history.index', [
        'type' => 'visit',
        'service_id' => $service->id,
        'sort_direction' => 'asc',
        'page' => 2,
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary.total', $count)
        ->where('history.total', $count)
        ->where('history.current_page', 2)
        ->has('history.data', $count - 5));

    $firstIds = collect($firstPage->viewData('page')['props']['history']['data'])->pluck('id');
    $secondIds = collect($secondPage->viewData('page')['props']['history']['data'])->pluck('id');

    expect($firstIds->intersect($secondIds))->toBeEmpty()
        ->and($firstIds->merge($secondIds)->sort()->values()->all())
        ->toBe($visits->pluck('id')->sort()->values()->all());
})->with([
    'empty' => 0,
    'one full page' => 5,
    'more than one page' => 8,
]);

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
