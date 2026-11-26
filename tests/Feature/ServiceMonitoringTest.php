<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

it('allows administrator and front office but denies unrelated roles', function () {
    foreach ([RoleName::ADMINISTRATOR, RoleName::FRONT_OFFICE] as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $this->actingAs($user)->get(route('service-monitoring.index'))->assertOk();
    }

    foreach ([RoleName::STAFF, RoleName::REGISTERED_VISITOR] as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $this->actingAs($user)->get(route('service-monitoring.index'))->assertForbidden();
    }
});

it('filters period and service and calculates summary without hiding inactive services', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $target = Service::factory()->create(['name' => 'Target']);
    Service::factory()->create(['name' => 'Tanpa Aktivitas']);
    $insideVisit = Visit::factory()->for($target)->walkIn()->completed()->create(['arrived_at' => '2026-09-10 03:00:00']);
    Visit::factory()->for($target)->walkIn()->create(['arrived_at' => '2026-08-10 03:00:00']);
    Appointment::factory()->for($target)->create(['scheduled_at' => '2026-09-11 03:00:00']);
    Feedback::factory()->for($insideVisit)->create(['rating' => 4, 'submitted_at' => '2026-09-10 04:00:00']);

    $response = $this->actingAs($admin)->get(route('service-monitoring.index', [
        'start_date' => '2026-09-01', 'end_date' => '2026-09-30', 'service_id' => $target->id,
    ]));

    $response->assertInertia(fn (Assert $page) => $page
        ->component('service-monitoring/index')
        ->where('summary.total_activity', 2)
        ->where('summary.direct_visits', 1)
        ->where('summary.appointments', 1)
        ->where('summary.active_services', 1)
        ->where('summary.average_rating', 4)
        ->where('summary.feedback_count', 1)
        ->where('summary.rating_distribution.1', 0)
        ->where('summary.rating_distribution.2', 0)
        ->where('summary.rating_distribution.3', 0)
        ->where('summary.rating_distribution.4', 1)
        ->where('summary.rating_distribution.5', 0)
        ->has('services.data', 1)
        ->where('services.per_page', 5)
        ->where('services.data.0.total_activity', 2)
        ->has('activityServices', 1)
        ->where('activityServices.0.total_activity', 2)
        ->has('ratedServices', 1)
        ->where('ratedServices.0.rating_average', 4)
        ->where('ratedServices.0.has_limited_data', true)
        ->where('unratedServicesCount', 0)
        ->where('mostPopularService.id', $target->id)
        ->where('lowestRatedService.id', $target->id)
        ->where('trend.grouping', 'day')
        ->has('trend.items', 30)
        ->where('trend.items.9.direct_visits', 1)
        ->where('trend.items.10.appointments', 1)
        ->has('insights', 3)
        ->missing('evaluationSummary')
        ->missing('priorities'),
    );
});

it('keeps activity and feedback aggregates internally consistent', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $first = Service::factory()->create();
    $second = Service::factory()->create();
    $firstVisit = Visit::factory()->for($first)->walkIn()->create(['arrived_at' => '2026-09-03 03:00:00']);
    $secondVisit = Visit::factory()->for($second)->walkIn()->create(['arrived_at' => '2026-09-04 03:00:00']);
    Appointment::factory()->for($first)->create(['scheduled_at' => '2026-09-05 03:00:00']);
    Feedback::factory()->for($firstVisit)->create(['rating' => 5, 'submitted_at' => '2026-09-03 04:00:00']);
    Feedback::factory()->for($secondVisit)->create(['rating' => 2, 'submitted_at' => '2026-09-04 04:00:00']);

    $response = $this->actingAs($admin)->get(route('service-monitoring.index', [
        'start_date' => '2026-09-01',
        'end_date' => '2026-09-07',
    ]))->assertOk();
    $props = $response->viewData('page')['props'];

    expect($props['summary']['total_activity'])
        ->toBe($props['summary']['direct_visits'] + $props['summary']['appointments'])
        ->toBe(collect($props['activityServices'])->sum('total_activity'))
        ->and(array_sum($props['summary']['rating_distribution']))
        ->toBe($props['summary']['feedback_count']);
});

it('returns visual rankings without evaluation table payload', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $attention = Service::factory()->create(['name' => 'Prioritas Beasiswa']);
    $good = Service::factory()->create(['name' => 'Baik Beasiswa']);
    $insufficient = Service::factory()->create(['name' => 'Kurang Beasiswa']);
    Service::factory()->create(['name' => 'Kosong Beasiswa']);
    Service::factory()->create(['name' => 'Tidak Cocok']);
    $attentionVisit = Visit::factory()->for($attention)->walkIn()->create(['arrived_at' => '2026-09-03 03:00:00']);
    $goodVisit = Visit::factory()->for($good)->walkIn()->create(['arrived_at' => '2026-09-03 03:00:00']);
    Visit::factory()->for($insufficient)->walkIn()->create(['arrived_at' => '2026-09-03 03:00:00']);
    Feedback::factory()->for($attentionVisit)->create(['rating' => 2]);
    Feedback::factory()->for($goodVisit)->create(['rating' => 4]);

    $this->actingAs($admin)->get(route('service-monitoring.index', [
        'start_date' => '2026-09-01', 'end_date' => '2026-09-05', 'search' => 'Beasiswa',
    ]))->assertInertia(fn (Assert $page) => $page
        ->has('activityServices', 3)
        ->where('ratedServices.0.id', $good->id)
        ->where('ratedServices.0.rating_average', 4)
        ->where('lowestRatedService.id', $attention->id)
        ->has('insights', 4)
        ->missing('evaluationSummary')
        ->missing('priorities'),
    );

    $this->actingAs($admin)->get(route('service-monitoring.index', [
        'start_date' => '2026-09-01', 'end_date' => '2026-09-05', 'service_id' => $good->id,
    ]))->assertInertia(fn (Assert $page) => $page
        ->has('activityServices', 1)
        ->where('activityServices.0.id', $good->id),
    );
});

it('handles no activity and feedback with compact empty payload', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $baselineServicesCount = Service::count();
    Service::factory()->count(11)->create();

    $this->actingAs($admin)->get(route('service-monitoring.index', ['start_date' => '2026-09-01', 'end_date' => '2026-09-30']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total_activity', 0)
            ->where('summary.average_rating', null)
            ->has('activityServices', 0)
            ->has('ratedServices', 0)
            ->where('unratedServicesCount', $baselineServicesCount + 11)
            ->where('mostPopularService', null)
            ->where('lowestRatedService', null)
            ->has('insights', 1)
            ->where('trend.grouping', 'day')
            ->has('trend.items', 30)
            ->has('services.data', 5)
            ->where('services.total', $baselineServicesCount + 11),
        );
});

it('aggregates hourly trend for a single day without exposing records', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $service = Service::factory()->create();
    Visit::factory()->for($service)->walkIn()->create(['arrived_at' => '2026-09-03 03:15:00']);
    Appointment::factory()->for($service)->create(['scheduled_at' => '2026-09-03 04:30:00']);

    $this->actingAs($admin)->get(route('service-monitoring.index', [
        'start_date' => '2026-09-03',
        'end_date' => '2026-09-03',
    ]))->assertInertia(fn (Assert $page) => $page
        ->where('trend.grouping', 'hour')
        ->has('trend.items', 24)
        ->where('trend.items.10.label', '10.00')
        ->where('trend.items.10.direct_visits', 1)
        ->where('trend.items.11.appointments', 1)
    );
});

it('authorizes monitoring exports', function () {
    $allowed = User::factory()->create();
    $allowed->assignRole(RoleName::FRONT_OFFICE->value);
    $denied = User::factory()->create();
    $denied->assignRole(RoleName::STAFF->value);

    $this->actingAs($allowed)->get(route('service-monitoring.export'))->assertOk()->assertDownload();
    $this->actingAs($denied)->get(route('service-monitoring.export'))->assertForbidden();
});

it('exports all matching services using date service and search filters without pagination', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $target = Service::factory()->create(['name' => 'Layanan Beasiswa Target', 'code' => 'BEA-01']);
    Service::factory()->create(['name' => 'Layanan Beasiswa Lain', 'code' => 'BEA-02']);
    Service::factory()->count(11)->create(['name' => fn (array $attributes) => 'Layanan Beasiswa '.$attributes['code']]);
    Visit::factory()->for($target)->walkIn()->create(['arrived_at' => '2026-09-03 03:00:00']);
    Visit::factory()->for($target)->walkIn()->create(['arrived_at' => '2026-08-03 03:00:00']);
    Appointment::factory()->for($target)->create(['scheduled_at' => '2026-09-04 03:00:00']);

    $response = $this->actingAs($admin)->get(route('service-monitoring.export', [
        'start_date' => '2026-09-01',
        'end_date' => '2026-09-05',
        'service_id' => $target->id,
        'search' => 'Target',
        'sort' => 'name_asc',
    ]));

    $response->assertOk()->assertDownload('Monitoring-Layanan-2026-09-01_sampai_2026-09-05.xlsx');
    $spreadsheet = IOFactory::load($response->baseResponse->getFile()->getPathname());
    $summary = $spreadsheet->getSheetByName('Ringkasan');
    $activity = $spreadsheet->getSheetByName('Aktivitas Layanan');

    expect($summary?->getCell('B3')->getValue())->toBe('Layanan Beasiswa Target')
        ->and($summary?->getCell('B7')->getValue())->toBe(2)
        ->and($activity?->getCell('B2')->getValue())->toBe('Layanan Beasiswa Target')
        ->and($activity?->getCell('C2')->getValue())->toBe(1)
        ->and($activity?->getCell('D2')->getValue())->toBe(1)
        ->and($activity?->getCell('E2')->getValue())->toBe(2)
        ->and($activity?->getCell('B3')->getValue())->toBeNull();
});

it('exports more than one page of matching services', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $baselineServicesCount = Service::count();
    Service::factory()->count(11)->create();

    $response = $this->actingAs($admin)->get(route('service-monitoring.export', [
        'start_date' => '2026-09-01',
        'end_date' => '2026-09-30',
    ]));
    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getSheetByName('Aktivitas Layanan');

    expect($sheet?->getHighestDataRow())->toBe(1 + $baselineServicesCount + 11);
});

it('exports four filtered sheets without personal visitor data', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $service = Service::factory()->create(['name' => 'Layanan Aman']);
    $visit = Visit::factory()->for($service)->walkIn()->create(['arrived_at' => '2026-09-03 03:00:00']);
    Feedback::factory()->for($visit)->create(['rating' => 2, 'submitted_at' => '2026-09-03 04:00:00']);
    Appointment::factory()->for($service)->create(['scheduled_at' => '2026-10-03 03:00:00']);

    $response = $this->actingAs($admin)->get(route('service-monitoring.export', [
        'start_date' => '2026-09-03',
        'end_date' => '2026-09-03',
        'service_id' => $service->id,
    ]));

    $response->assertDownload('Monitoring-Layanan-2026-09-03.xlsx');
    $spreadsheet = IOFactory::load($response->baseResponse->getFile()->getPathname());
    $detail = $spreadsheet->getSheetByName('Detail Aktivitas');
    $rating = $spreadsheet->getSheetByName('Rating Layanan');
    $serialized = collect($spreadsheet->getAllSheets())->flatMap(fn ($sheet) => $sheet->toArray())->flatten()->implode(' ');

    expect($spreadsheet->getSheetNames())->toBe(['Ringkasan', 'Aktivitas Layanan', 'Rating Layanan', 'Detail Aktivitas'])
        ->and($detail?->getHighestDataRow())->toBe(2)
        ->and($detail?->getCell('B2')->getValue())->toBe('Kunjungan Langsung')
        ->and($rating?->getCell('C2')->getValue())->toBe(1)
        ->and($rating?->getCell('D2')->getValue())->toBe(2.0)
        ->and($serialized)->not->toContain('Email', 'Telepon', 'Alamat');
});

it('rejects manipulated export filters before querying data', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->actingAs($admin)->get(route('service-monitoring.export', [
        'start_date' => '2026-09-30',
        'end_date' => '2026-09-01',
        'service_id' => User::factory()->create()->id,
    ]))->assertSessionHasErrors(['start_date', 'end_date', 'service_id']);
});

it('validates inverted date ranges', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->actingAs($admin)->get(route('service-monitoring.index', ['start_date' => '2026-09-30', 'end_date' => '2026-09-01']))
        ->assertSessionHasErrors(['start_date', 'end_date']);
});
