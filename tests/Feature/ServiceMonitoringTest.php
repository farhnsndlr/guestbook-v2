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
        ->has('services.data', 1)
        ->where('services.data.0.total_activity', 2)
        ->where('services.data.0.feedback_count', 1)
        ->where('services.data.0.rating_average', 4),
    );
});

it('categorizes evaluation alerts and limits priorities to attention services using active filters', function () {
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
        ->where('evaluationSummary.attention.count', 1)
        ->where('evaluationSummary.insufficient_data.count', 1)
        ->where('evaluationSummary.good.count', 1)
        ->where('evaluationSummary.no_data.count', 1)
        ->has('priorities', 1)
        ->where('priorities.0.id', $attention->id)
        ->where('priorities.0.evaluation', 'attention')
        ->where('priorities.0.evaluation_reason', 'Rating rata-rata layanan berada di bawah standar evaluasi.'),
    );

    $this->actingAs($admin)->get(route('service-monitoring.index', [
        'start_date' => '2026-09-01', 'end_date' => '2026-09-05', 'service_id' => $good->id,
    ]))->assertInertia(fn (Assert $page) => $page
        ->where('evaluationSummary.attention.count', 0)
        ->where('evaluationSummary.good.count', 1)
        ->has('priorities', 0),
    );
});

it('handles no activity and feedback and paginates services', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    Service::factory()->count(11)->create();

    $this->actingAs($admin)->get(route('service-monitoring.index', ['start_date' => '2026-09-01', 'end_date' => '2026-09-30']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('services.data', 10)
            ->where('services.last_page', 2)
            ->where('services.data.0.evaluation', 'no_data')
            ->where('services.data.0.rating_average', null),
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

    $response->assertOk()->assertDownload('monitoring-layanan-2026-09-01-sampai-2026-09-05.xlsx');
    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();

    expect($sheet->getCell('B5')->getValue())->toBe('Layanan Beasiswa Target')
        ->and($sheet->getCell('B8')->getValue())->toBe('Layanan Beasiswa Target')
        ->and($sheet->getCell('D8')->getValue())->toBe(1)
        ->and($sheet->getCell('E8')->getValue())->toBe(1)
        ->and($sheet->getCell('F8')->getValue())->toBe(2)
        ->and($sheet->getCell('B9')->getValue())->toBeNull();
});

it('exports more than one page of matching services', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    Service::factory()->count(11)->create();

    $response = $this->actingAs($admin)->get(route('service-monitoring.export', [
        'start_date' => '2026-09-01',
        'end_date' => '2026-09-30',
    ]));
    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();

    expect($sheet->getHighestDataRow())->toBe(18);
});

it('validates inverted date ranges', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->actingAs($admin)->get(route('service-monitoring.index', ['start_date' => '2026-09-30', 'end_date' => '2026-09-01']))
        ->assertSessionHasErrors(['start_date', 'end_date']);
});
