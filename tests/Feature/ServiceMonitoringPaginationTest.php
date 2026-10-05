<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use App\Services\RbacService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
    $this->admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $this->period = ['start_date' => '2026-10-05', 'end_date' => '2026-10-05'];
});

test('detail paginates mixed activities in database with stable timestamp id type order', function (int $total) {
    expect(in_array(DB::connection()->getDriverName(), ['sqlite', 'mysql'], true))->toBeTrue();
    $service = Service::factory()->create();
    $expected = collect();
    for ($i = 0; $i < $total; $i++) {
        $isVisit = $i % 2 === 0;
        $id = sprintf('00000000-0000-4000-8000-%012d', intdiv($i, 2) + 1);
        $date = $i < 2 ? '2026-10-05 04:00:00' : '2026-10-05 03:00:00';
        $model = $isVisit ? Visit::class : Appointment::class;
        $activity = $model::factory()->create(['id' => $id, 'service_id' => $service->id,
            $isVisit ? 'arrived_at' : 'scheduled_at' => $date]);
        $expected->push(['id' => $id, 'type' => $isVisit ? 'visit' : 'appointment', 'date' => $date]);
        if (! $isVisit) {
            Visit::factory()->create(['service_id' => $service->id, 'appointment_id' => $activity->id, 'arrived_at' => $date]);
        }
    }
    $expected = $expected->sortBy([['date', 'asc'], ['id', 'asc'], ['type', 'asc']])
        ->map(fn (array $row): string => $row['type'].':'.$row['id'])->values()->all();
    $seen = [];
    $lastPage = max(1, (int) ceil($total / 5));
    $this->actingAs($this->admin);
    for ($page = 1; $page <= $lastPage + 1; $page++) {
        $dispatcher = Model::getEventDispatcher();
        Model::setEventDispatcher(clone $dispatcher);
        $hydrated = 0;
        foreach ([Visit::class, Appointment::class] as $model) {
            $model::retrieved(function (Model $activity) use (&$hydrated): void {
                if (array_key_exists('service_id', $activity->getAttributes()) && array_key_exists('id', $activity->getAttributes())) {
                    $hydrated++;
                }
            });
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $detail = $this->get(route('service-monitoring.show', [$service, ...$this->period, 'page' => $page, 'per_page' => 100]))
                ->assertOk()->viewData('page')['props']['service'];
            $queries = collect(DB::getQueryLog())->pluck('query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
            Model::setEventDispatcher($dispatcher);
        }
        $activities = $detail['activities'];
        expect($hydrated)->toBe(count($activities['data']))
            ->and($activities['total'])->toBe($total)
            ->and($activities['per_page'])->toBe(5)
            ->and($activities['current_page'])->toBe($page)
            ->and($activities['last_page'])->toBe($lastPage)
            ->and($activities['data'])->toHaveCount(max(0, min(5, $total - ($page - 1) * 5)))
            ->and($detail['total_activity'])->toBe($total)
            ->and(collect($detail['trend'])->sum('total'))->toBe($total);
        if ($total > 0) {
            $expectedOrder = DB::connection()->getDriverName() === 'mysql'
                ? 'order by `activity_date` asc, `id` asc, `type` asc'
                : 'order by "activity_date" asc, "id" asc, "type" asc';
            expect($queries->contains(fn (string $sql): bool => str_contains($sql, 'union all') && str_contains($sql, 'limit 5') && str_contains($sql, $expectedOrder)))->toBeTrue();
        }
        if ($page > $lastPage) {
            expect($activities['data'])->toBe([])->and($activities['from'])->toBeNull()->and($activities['to'])->toBeNull();
        }
        foreach ($activities['data'] as $activity) {
            $seen[] = $activity['type'].':'.$activity['id'];
        }
    }
    expect($seen)->toBe($expected)->and(array_unique($seen))->toHaveCount($total);
})->with([0, 1, 5, 6, 13]);

test('detail team summary includes off page unassigned legacy and inactive assignments', function () {
    $service = Service::factory()->create();
    $team = Team::factory()->create();
    $inactive = Team::factory()->create(['is_active' => false]);
    $staff = Staff::factory()->create();
    Visit::factory()->count(5)->for($service)->create(['team_id' => $team->id, 'staff_id' => $staff->id, 'arrived_at' => '2026-10-05 02:00:00']);
    foreach ([['team_id' => null, 'staff_id' => null], ['team_id' => null, 'staff_id' => $staff->id], ['team_id' => $inactive->id, 'staff_id' => $staff->id]] as $assignment) {
        Visit::factory()->for($service)->create([...$assignment, 'arrived_at' => '2026-10-05 03:00:00']);
    }
    $this->actingAs($this->admin);
    foreach ([1, 2, 99] as $page) {
        $props = $this->get(route('service-monitoring.show', [$service, ...$this->period, 'page' => $page]))->assertOk()->viewData('page')['props'];
        expect($props['service']['teams'])->toEqualCanonicalizing([$team->name, $inactive->name, 'Legacy', 'Belum ditugaskan'])
            ->and($props['service']['activities']['total'])->toBe(8)
            ->and(collect($props['teams'])->pluck('id'))->not->toContain($inactive->id);
    }
});

test('detail pagination preserves filters global kpi team labels and full authorized export', function () {
    $service = Service::factory()->create(['name' => 'Pagination Target']);
    $team = Team::factory()->create();
    $visits = Visit::factory()->count(11)->for($service)->completed()->create(['team_id' => $team->id, 'arrived_at' => '2026-10-05 03:00:00']);
    foreach ($visits as $visit) {
        Feedback::factory()->for($visit)->create(['rating' => 4]);
    }
    Visit::factory()->for($service)->create(['arrived_at' => '2026-10-04 03:00:00']);
    Appointment::factory()->for($service)->create(['scheduled_at' => '2026-10-05 03:00:00']);
    $filters = [...$this->period, 'service_id' => $service->id, 'team_id' => $team->id,
        'activity_type' => 'visit', 'status' => 'Completed', 'search' => 'Target', 'sort' => 'rating_desc'];
    $returnTo = '/monitoring-layanan?'.http_build_query([...$filters, 'page' => 3]);
    $this->actingAs($this->admin);
    $url = route('service-monitoring.show', [$service, ...$filters, 'page' => 2, 'return_to' => $returnTo]);
    $props = $this->get($url)->assertOk()->viewData('page')['props'];
    $detail = $props['service'];
    expect($detail['activities']['data'])->toHaveCount(5)
        ->and($detail['activities']['total'])->toBe(11)
        ->and($detail['total_activity'])->toBe(11)
        ->and($detail['direct_visits'])->toBe(11)->and($detail['appointments'])->toBe(0)
        ->and($detail['feedback_count'])->toBe(11)->and($detail['rating_average'])->toEqual(4)
        ->and($detail['rating_distribution'][4])->toBe(11)
        ->and($detail['teams'])->toBe([$team->name])
        ->and($props['filters'])->toBe($filters)->and($props['return_to'])->toBe($returnTo);
    parse_str(parse_url($detail['activities']['next_page_url'], PHP_URL_QUERY), $query);
    expect($query)->toMatchArray([...$filters, 'page' => '3', 'return_to' => $returnTo]);
    $last = $this->get($detail['activities']['next_page_url'])->assertOk()->viewData('page')['props']['service'];
    expect($last['activities']['data'])->toHaveCount(1)->and($last['total_activity'])->toBe(11);
    $reset = $this->get(route('service-monitoring.show', [$service, ...$this->period]))->assertOk()->viewData('page')['props'];
    expect($reset['service']['activities']['current_page'])->toBe(1)->and($reset['service']['total_activity'])->toBe(12);

    foreach ([RoleName::ADMINISTRATOR, RoleName::FRONT_OFFICE] as $role) {
        $user = User::factory()->create()->assignRole($role);
        $download = $this->actingAs($user)->get(route('service-monitoring.export', [...$filters, 'page' => 3]))->assertOk()->assertDownload();
        $book = IOFactory::load($download->baseResponse->getFile()->getPathname());
        try {
            expect($book->getSheetByName('Detail Aktivitas')->getHighestDataRow())->toBe(12)
                ->and($book->getSheetByName('Ringkasan')->getCell('B7')->getValue())->toBe(11);
        } finally {
            $book->disconnectWorksheets();
        }
    }
    foreach ([RoleName::STAFF, RoleName::REGISTERED_VISITOR] as $role) {
        $user = User::factory()->create()->assignRole($role);
        $this->actingAs($user)->get($url)->assertForbidden();
        $this->get(route('service-monitoring.export', [...$filters, 'page' => 3]))->assertForbidden();
    }
});
