<?php

use App\Enums\AppointmentStatus;
use App\Enums\RoleName;
use App\Enums\VisitStatus;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\AppointmentReminderService;
use App\Services\AppointmentWorkflowService;
use App\Services\RbacService;
use App\Services\ServiceMonitoringService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
    $this->travelTo(now()->parse('2026-10-05 03:00:00 UTC'));
    Mail::fake();
    $this->admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $this->period = ['start_date' => '2026-10-05', 'end_date' => '2026-10-05'];
});

afterEach(fn () => $this->travelBack());

/** @return array{service: Service, other: Service, team: Team, inactive: Team, staff: Staff, visit: Visit, appointment: Appointment, linked: Visit, unassigned: Visit, legacy: Appointment, historical: Visit} */
function stageSixMonitoringFixture(): array
{
    $service = Service::factory()->create(['name' => 'Monitoring Target', 'code' => 'MON-S6', 'queue_prefix' => 'M6']);
    $other = Service::factory()->create(['name' => 'Other Service', 'code' => 'MON-OTHER', 'queue_prefix' => 'MO', 'is_active' => false]);
    $team = Team::factory()->create(['code' => 'TIM-MONITORING-RAHASIA-STAGE-6', 'name' => 'Tim Monitoring Rahasia '.Str::uuid(), 'is_active' => true]);
    $inactive = Team::factory()->create(['is_active' => false]);
    $staff = Staff::factory()->create();
    foreach ([$team, $inactive, Team::factory()->create()] as $mappedTeam) {
        foreach ([$service, $other] as $mappedService) {
            $mappedTeam->services()->attach($mappedService, ['id' => Str::uuid(), 'is_active' => true]);
        }
        $mappedTeam->staff()->attach($staff, ['id' => Str::uuid(), 'is_active' => true]);
    }
    $attributes = ['service_id' => $service->id, 'staff_id' => $staff->id, 'team_id' => $team->id];
    $visit = Visit::factory()->walkIn()->completed()->create([...$attributes, 'arrived_at' => now()]);
    $appointment = Appointment::factory()->create([...$attributes, 'scheduled_at' => now(), 'status' => 'Completed', 'completed_at' => now()]);
    $linked = Visit::factory()->appointment()->completed()->create([...$attributes, 'appointment_id' => $appointment->id, 'visitor_id' => $appointment->visitor_id, 'arrived_at' => now()]);
    $unassigned = Visit::factory()->create([...$attributes, 'staff_id' => null, 'team_id' => null, 'arrived_at' => now()]);
    $legacy = Appointment::factory()->create([...$attributes, 'team_id' => null, 'scheduled_at' => now(), 'status' => 'Approved']);
    $historical = Visit::factory()->create([...$attributes, 'service_id' => $other->id, 'team_id' => $inactive->id, 'arrived_at' => now()]);
    Feedback::factory()->create(['visit_id' => $visit->id, 'appointment_id' => null, 'rating' => 5]);
    Feedback::factory()->create(['visit_id' => null, 'appointment_id' => $appointment->id, 'rating' => 3]);
    Feedback::factory()->create(['visit_id' => $linked->id, 'appointment_id' => null, 'rating' => 1]);

    return compact('service', 'other', 'team', 'inactive', 'staff', 'visit', 'appointment', 'linked', 'unassigned', 'legacy', 'historical');
}

function stageSixAssertPrivate(string $content, Team $team): void
{
    foreach ([$team->id, $team->code, $team->name] as $secret) {
        expect($content)->not->toContain($secret);
    }
}

test('monitoring team labels bound hydration and query growth', function (string $method) {
    $fixture = stageSixMonitoringFixture();
    $fixture['inactive']->delete();
    $fixture['unassigned']->update(['team_id' => $fixture['team']->id]);
    $monitoring = app(ServiceMonitoringService::class);
    $filters = $monitoring->normalizeFilters($this->period);
    $measure = function () use ($monitoring, $filters, $method): array {
        $dispatcher = Model::getEventDispatcher();
        Model::setEventDispatcher(clone $dispatcher);
        $hydrated = [];
        foreach ([Visit::class, Appointment::class] as $model) {
            $model::retrieved(function (Model $activity) use (&$hydrated): void {
                $hydrated[] = $activity->getAttributes();
            });
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $result = $monitoring->{$method}($filters);

            return [$result, $hydrated, count(DB::getQueryLog())];
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
            Model::setEventDispatcher($dispatcher);
        }
    };
    [, $initialHydrated, $initialQueries] = $measure();
    expect($initialHydrated)->toHaveCount(5);

    foreach (Staff::factory()->count(5)->create() as $staff) {
        foreach (['visit', 'appointment', 'historical', 'legacy', 'unassigned'] as $key) {
            $activity = $fixture[$key];
            for ($i = 0; $i < 4; $i++) {
                $activity->replicate(['feedback_token'])->fill(['staff_id' => $activity->staff_id === null ? null : $staff->id])->save();
            }
        }
    }
    [$after, $grownHydrated, $grownQueries] = $measure();
    expect($grownHydrated)->toHaveCount(5)
        ->and($grownQueries)->toBe($initialQueries);
    foreach ($grownHydrated as $attributes) {
        expect(array_keys($attributes))->toEqualCanonicalizing(['service_id', 'team_id', 'is_unassigned']);
    }

    if ($method !== 'visualizations') {
        $services = collect($after->all())->keyBy('id');
        expect($services[$fixture['service']->id]['teams'])->toEqualCanonicalizing([$fixture['team']->name, 'Legacy', 'Belum ditugaskan'])
            ->and($services[$fixture['other']->id]['teams'])->toBe([$fixture['inactive']->name]);
    } else {
        expect($after['activityServices']->sum('total_activity'))->toBe(105);
    }

    foreach (Service::factory()->count(3)->create() as $service) {
        foreach (['visit', 'appointment'] as $key) {
            $fixture[$key]->replicate(['feedback_token'])->fill(['service_id' => $service->id])->save();
        }
    }
    [, $moreServicesHydrated, $moreServicesQueries] = $measure();
    expect($moreServicesHydrated)->toHaveCount(11)
        ->and($moreServicesQueries)->toBe($initialQueries);
})->with(['performance', 'performanceForExport', 'visualizations']);

test('stage six aggregates count records not mappings or linked visits and preserve historical teams', function () {
    $fixture = stageSixMonitoringFixture();
    $response = $this->actingAs($this->admin)->get(route('service-monitoring.index', $this->period))->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->component('service-monitoring/index')
        ->where('summary.total_activity', 5)->where('summary.direct_visits', 3)->where('summary.appointments', 2)
        ->where('summary.feedback_count', 3)->where('summary.average_rating', 3)
        ->where('summary.rating_distribution', ['1' => 1, '2' => 0, '3' => 1, '4' => 0, '5' => 1])
        ->where('summary.active_services', 2)->where('services.total', Service::count()));
    $props = $response->viewData('page')['props'];
    $services = collect($props['services']['data'])->keyBy('id');
    expect($services[$fixture['service']->id]['teams'])->toEqualCanonicalizing([$fixture['team']->name, 'Legacy', 'Belum ditugaskan'])
        ->and($services[$fixture['other']->id]['teams'])->toBe([$fixture['inactive']->name])
        ->and(collect($props['teams'])->pluck('id'))->toContain($fixture['team']->id)->not->toContain($fixture['inactive']->id)
        ->and($services->sum('total_activity'))->toBe(5)
        ->and($services->sum('feedback_count'))->toBe(3)
        ->and(collect($props['activityServices'])->sum('total_activity'))->toBe(5)
        ->and(collect($props['trend']['items'])->sum('direct_visits'))->toBe(3)
        ->and(collect($props['trend']['items'])->sum('appointments'))->toBe(2);

    $detail = $this->get(route('service-monitoring.show', [$fixture['service'], ...$this->period]))->assertOk();
    $detail->assertInertia(fn (Assert $page) => $page->component('service-monitoring/show')
        ->where('service.total_activity', 4)->where('service.feedback_count', 3)->where('service.rating_average', 3)
        ->has('service.activities.data', 4));
    $activities = collect($detail->viewData('page')['props']['service']['activities']['data'])->keyBy('id');
    expect($activities->keys())->not->toContain($fixture['linked']->id)
        ->and($activities[$fixture['appointment']->id]['rating'])->toEqual(2)
        ->and($activities[$fixture['visit']->id]['assignment_status'])->toBe('assigned')
        ->and($activities[$fixture['unassigned']->id]['assignment_status'])->toBe('unassigned')
        ->and($activities[$fixture['legacy']->id]['assignment_status'])->toBe('legacy');
});

test('stage six filters remain consistent across index detail and workbook', function (string $filter, int $visits, int $appointments, int $feedback) {
    $fixture = stageSixMonitoringFixture();
    $filters = [...$this->period, ...match ($filter) {
        'team' => ['team_id' => $fixture['team']->id],
        'unassigned', 'legacy' => ['team_id' => $filter],
        'visit', 'appointment' => ['activity_type' => $filter],
        'status' => ['status' => 'Completed'],
        'service' => ['service_id' => $fixture['service']->id],
        'search' => ['search' => 'MON-S6'],
        'date' => ['start_date' => '2026-10-06', 'end_date' => '2026-10-06'],
        'combined' => ['team_id' => $fixture['team']->id, 'activity_type' => 'appointment', 'status' => 'Completed', 'service_id' => $fixture['service']->id, 'search' => 'Target'],
        'empty' => ['search' => 'No matching service'],
    }];
    $response = $this->actingAs($this->admin)->get(route('service-monitoring.index', $filters))->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->where('summary.direct_visits', $visits)
        ->where('summary.appointments', $appointments)->where('summary.total_activity', $visits + $appointments)
        ->where('summary.feedback_count', $feedback));
    $props = $response->viewData('page')['props'];
    expect(collect($props['services']['data'])->sum('total_activity'))->toBe($visits + $appointments)
        ->and(array_sum($props['summary']['rating_distribution']))->toBe($feedback)
        ->and(collect($props['trend']['items'])->sum('direct_visits'))->toBe($visits)
        ->and(collect($props['trend']['items'])->sum('appointments'))->toBe($appointments);
    $detailTotal = 0;
    $detailFeedback = 0;
    foreach ([$fixture['service'], $fixture['other']] as $service) {
        if (isset($filters['service_id']) && $filters['service_id'] !== $service->id) {
            continue;
        }
        $detail = $this->get(route('service-monitoring.show', [$service, ...$filters]))->assertOk()->viewData('page')['props']['service'];
        $detailTotal += $detail['total_activity'];
        $detailFeedback += $detail['feedback_count'];
        expect($detail['activities']['data'])->toHaveCount(min(5, $detail['total_activity']))
            ->and($detail['activities']['total'])->toBe($detail['total_activity']);
    }
    expect($detailTotal)->toBe($visits + $appointments)->and($detailFeedback)->toBe($feedback);
    $download = $this->get(route('service-monitoring.export', $filters))->assertOk()->assertDownload();
    $book = IOFactory::load($download->baseResponse->getFile()->getPathname());
    try {
        expect($book->getSheetByName('Detail Aktivitas')->getHighestDataRow())->toBe($visits + $appointments + 1);
        if ($visits + $appointments === 0) {
            expect($book->getSheetByName('Ringkasan')->getCell('B12')->getValue())->toBe('-');
            if ($filter === 'empty') {
                expect($book->getSheetByName('Aktivitas Layanan')->getHighestDataRow())->toBe(1)
                    ->and($book->getSheetByName('Rating Layanan')->getHighestDataRow())->toBe(1);
            }
        }
        expect($book->getSheetByName('Ringkasan')->getCell('B7')->getValue())->toBe($visits + $appointments)
            ->and($book->getSheetByName('Ringkasan')->getCell('B11')->getValue())->toBe($feedback);
    } finally {
        $book->disconnectWorksheets();
    }
})->with([
    'team' => ['team', 1, 1, 3], 'unassigned' => ['unassigned', 1, 0, 0], 'legacy' => ['legacy', 0, 1, 0],
    'visits' => ['visit', 3, 0, 1], 'appointments' => ['appointment', 0, 2, 2], 'status' => ['status', 1, 1, 3],
    'service' => ['service', 2, 2, 3], 'search code' => ['search', 2, 2, 3], 'date' => ['date', 0, 0, 0],
    'combined' => ['combined', 0, 1, 2], 'empty' => ['empty', 0, 0, 0],
]);

test('stage six accepts every activity status and excludes cancelled and rejected by default', function (string $model, string $status) {
    $service = Service::factory()->create();
    $isVisit = $model === Visit::class;
    $model::factory()->create(['service_id' => $service->id, 'staff_id' => null,
        $isVisit ? 'arrived_at' : 'scheduled_at' => now(), $isVisit ? 'visit_status' : 'status' => $status]);
    $this->actingAs($this->admin)->get(route('service-monitoring.index', [...$this->period, 'status' => $status]))
        ->assertInertia(fn (Assert $page) => $page->where('summary.total_activity', 1));
    $this->get(route('service-monitoring.index', $this->period))
        ->assertInertia(fn (Assert $page) => $page->where('summary.total_activity', ! $isVisit && in_array($status, ['Cancelled', 'Rejected']) ? 0 : 1));
})->with([
    ...collect(VisitStatus::cases())->mapWithKeys(fn (VisitStatus $status): array => ['visit '.$status->value => [Visit::class, $status->value]])->all(),
    ...collect(AppointmentStatus::cases())->mapWithKeys(fn (AppointmentStatus $status): array => ['appointment '.$status->value => [Appointment::class, $status->value]])->all(),
]);

test('stage six sort filters preserve team scoped aggregates', function (string $sort, string $first) {
    $fixture = stageSixMonitoringFixture();
    $expected = in_array($sort, ['activity_asc', 'name_asc'], true)
        ? Service::query()->where('code', 'KORESPONDENSI-PIMPINAN')->value('id')
        : $fixture[$first]->id;
    $this->actingAs($this->admin)->get(route('service-monitoring.index', [...$this->period, 'sort' => $sort]))
        ->assertInertia(fn (Assert $page) => $page->where('filters.sort', $sort)
            ->where('services.data.0.id', $expected)->where('summary.total_activity', 5)
            ->where('summary.feedback_count', 3));
})->with([
    ['activity_desc', 'service'], ['activity_asc', 'other'], ['rating_desc', 'service'],
    ['rating_asc', 'service'], ['name_asc', 'service'],
]);

test('stage six date boundaries use Jakarta and reset clears all optional filters', function () {
    $fixture = stageSixMonitoringFixture();
    foreach (['2026-10-04 16:59:59', '2026-10-04 17:00:00', '2026-10-05 16:59:59', '2026-10-05 17:00:00'] as $date) {
        Visit::factory()->create(['service_id' => $fixture['service']->id, 'arrived_at' => $date, 'staff_id' => null]);
    }
    $this->actingAs($this->admin)->get(route('service-monitoring.index', [...$this->period, 'team_id' => 'legacy', 'activity_type' => 'appointment', 'status' => 'Approved', 'search' => 'Target', 'service_id' => $fixture['service']->id, 'sort' => 'rating_desc']))->assertOk();
    $this->get(route('service-monitoring.index', [...$this->period, 'team_id' => '', 'activity_type' => '', 'status' => '', 'service_id' => '', 'search' => '', 'sort' => 'activity_desc']))
        ->assertInertia(fn (Assert $page) => $page->where('filters', [...$this->period, 'service_id' => null, 'team_id' => null, 'activity_type' => null, 'status' => null, 'search' => '', 'sort' => 'activity_desc'])
            ->where('summary.total_activity', 7));
    $this->get(route('service-monitoring.index'))->assertInertia(fn (Assert $page) => $page
        ->where('filters.start_date', '2026-10-05')->where('filters.end_date', '2026-10-05')->where('summary.total_activity', 7));
});

test('stage six invalid filters are rejected on every monitoring endpoint', function (string $field, mixed $value) {
    $service = Service::factory()->create();
    $value = match ($value) {
        'inactive-team' => Team::factory()->create(['is_active' => false])->id,
        'deleted-team' => tap(Team::factory()->create(), fn (Team $team) => $team->delete())->id,
        'deleted-service' => tap(Service::factory()->create(), fn (Service $service) => $service->delete())->id,
        default => $value,
    };
    $this->actingAs($this->admin);
    foreach (['index', 'show', 'export'] as $endpoint) {
        $this->getJson(route('service-monitoring.'.$endpoint, [...($endpoint === 'show' ? ['service' => $service] : []), ...$this->period, $field => $value]))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
    }
})->with([
    ['team_id', 'not-a-uuid'], ['team_id', '00000000-0000-4000-8000-000000000001'], ['team_id', ['legacy']],
    ['team_id', 'inactive-team'], ['team_id', 'deleted-team'], ['activity_type', 'all'], ['status', 'Invalid'],
    ['service_id', 'invalid'], ['service_id', 'deleted-service'], ['search', str_repeat('x', 101)], ['search', ['Target']],
    ['start_date', '2026-02-30'], ['end_date', '2026-10-04'], ['sort', 'invalid'], ['page', 0],
]);

test('stage six current assignment wins over immutable history and stale linked visit assignment', function () {
    $fixture = stageSixMonitoringFixture();
    $appointment = $fixture['appointment'];
    $appointment->assignmentHistories()->create(['action' => 'assigned', 'new_team_id' => $fixture['inactive']->id, 'new_staff_id' => $fixture['staff']->id, 'assigned_by' => $this->admin->id]);
    $fixture['linked']->update(['team_id' => $fixture['inactive']->id]);
    $this->actingAs($this->admin)->get(route('service-monitoring.show', [$fixture['service'], ...$this->period, 'team_id' => $fixture['team']->id, 'activity_type' => 'appointment']))
        ->assertInertia(fn (Assert $page) => $page->has('service.activities.data', 1)->where('service.activities.data.0.team', $fixture['team']->name)->where('service.feedback_count', 2));
    $appointment->update(['team_id' => null, 'staff_id' => null]);
    $this->get(route('service-monitoring.show', [$fixture['service'], ...$this->period, 'team_id' => 'unassigned', 'activity_type' => 'appointment']))
        ->assertInertia(fn (Assert $page) => $page->has('service.activities.data', 1)->where('service.activities.data.0.team', 'Belum ditugaskan')->where('service.activities.data.0.assignment_status', 'unassigned')->where('service.feedback_count', 2));
    $this->get(route('service-monitoring.index', [...$this->period, 'team_id' => $fixture['team']->id]))
        ->assertInertia(fn (Assert $page) => $page->where('summary.total_activity', 1)->where('summary.feedback_count', 1));
});

test('stage six workbook has team headers null ratings legacy labels no duplicates and literal formula text', function () {
    $fixture = stageSixMonitoringFixture();
    $formula = '=HYPERLINK("https://example.test","unsafe")';
    $fixture['team']->update(['name' => $formula]);
    $fixture['visit']->update(['notes' => $formula, 'meeting_result' => $formula, 'follow_up' => $formula]);
    $download = $this->actingAs($this->admin)->get(route('service-monitoring.export', [...$this->period, 'page' => 2]))
        ->assertOk()->assertDownload('Monitoring-Layanan-2026-10-05.xlsx')
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->assertHeaderContains('content-disposition', 'attachment;');
    $book = IOFactory::load($download->baseResponse->getFile()->getPathname());
    try {
        expect($book->getSheetNames())->toBe(['Ringkasan', 'Aktivitas Layanan', 'Rating Layanan', 'Detail Aktivitas']);
        $activity = $book->getSheetByName('Aktivitas Layanan');
        $rating = $book->getSheetByName('Rating Layanan');
        $detail = $book->getSheetByName('Detail Aktivitas');
        expect($activity->getCell('F1')->getValue())->toBe('Tim')->and($rating->getCell('E1')->getValue())->toBe('Tim')
            ->and($detail->rangeToArray('M1:O1')[0])->toBe(['Tim', 'Status Penugasan', 'Rating'])
            ->and($activity->getHighestDataRow())->toBe(Service::count() + 1)->and($detail->getHighestDataRow())->toBe(6);
        $rows = collect(array_slice($detail->toArray(null, false, false), 1));
        expect($rows->where(13, 'legacy'))->toHaveCount(1)->and($rows->where(13, 'unassigned'))->toHaveCount(1)
            ->and($rows->where(1, 'Janji Temu'))->toHaveCount(2)
            ->and($rows->firstWhere(13, 'legacy')[12])->toBe('Legacy')
            ->and($rows->firstWhere(13, 'unassigned')[12])->toBe('Belum ditugaskan')
            ->and($rows->firstWhere(13, 'unassigned')[14])->toBeNull();
        $formulaCells = 0;
        foreach ($book->getAllSheets() as $sheet) {
            foreach ($sheet->getCoordinates() as $coordinate) {
                $cell = $sheet->getCell($coordinate);
                expect($cell->getDataType())->not->toBe(DataType::TYPE_FORMULA);
                if ($cell->getValue() === $formula) {
                    $formulaCells++;
                    expect($cell->getDataType())->toBe(DataType::TYPE_STRING);
                }
            }
        }
        expect($formulaCells)->toBeGreaterThanOrEqual(5);
    } finally {
        $book->disconnectWorksheets();
    }
});

test('stage six every role is authorized independently for index detail and export including team filters', function (?string $role) {
    $fixture = stageSixMonitoringFixture();
    if ($role !== null) {
        $user = User::factory()->create();
        if ($role !== 'no-role') {
            $user->assignRole($role);
        }
        $this->actingAs($user);
    }
    foreach (['index', 'show', 'export'] as $endpoint) {
        foreach ([[], ['team_id' => $fixture['team']->id]] as $filter) {
            $response = $this->get(route('service-monitoring.'.$endpoint, [...($endpoint === 'show' ? ['service' => $fixture['service']] : []), ...$this->period, ...$filter]));
            if ($role === null) {
                $response->assertRedirect(route('login'));
            } elseif (in_array($role, [RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value])) {
                $response->assertOk();
                if ($endpoint === 'export') {
                    $response->assertDownload();
                    $book = IOFactory::load($response->baseResponse->getFile()->getPathname());
                    try {
                        expect(json_encode($book->getSheetByName('Detail Aktivitas')->toArray(), JSON_THROW_ON_ERROR))->toContain($fixture['team']->name);
                    } finally {
                        $book->disconnectWorksheets();
                    }
                } else {
                    $props = $response->viewData('page')['props'];
                    expect(json_encode($props, JSON_THROW_ON_ERROR))->toContain($fixture['team']->name)
                        ->and($props['layout_variant'])->toBe($role === RoleName::FRONT_OFFICE->value ? 'front_office' : 'admin');
                }
            } else {
                $response->assertForbidden();
                stageSixAssertPrivate($response->getContent(), $fixture['team']);
            }
        }
    }
})->with([...RoleName::values(), 'no-role', null]);

test('stage six registered visitor remains denied even with monitoring permission and administrator role', function () {
    $user = User::factory()->create()->assignRole([RoleName::REGISTERED_VISITOR, RoleName::ADMINISTRATOR]);
    $user->givePermissionTo('monitoring.view');
    $service = Service::factory()->create();
    foreach (['index', 'show', 'export'] as $endpoint) {
        $this->actingAs($user)->get(route('service-monitoring.'.$endpoint, $endpoint === 'show' ? [$service] : []))->assertForbidden();
    }
});

test('stage six secret team stays out of visitor public inertia mail notifications and visitor workbook', function () {
    $fixture = stageSixMonitoringFixture();
    $user = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR);
    $visitor = Visitor::factory()->create(['user_id' => $user->id, 'email' => $user->email]);
    foreach (['visit', 'appointment', 'linked'] as $key) {
        $fixture[$key]->update(['visitor_id' => $visitor->id]);
    }
    $feedback = Feedback::where('appointment_id', $fixture['appointment']->id)->sole();
    DatabaseNotification::forceCreate([
        'id' => (string) Str::uuid(), 'type' => 'meeting.assigned',
        'notifiable_type' => User::class, 'notifiable_id' => $user->id,
        'data' => json_encode(['title' => $fixture['team']->name, 'message' => $fixture['team']->code, 'url' => '/teams/'.$fixture['team']->id], JSON_THROW_ON_ERROR),
    ]);
    expect($user->notifications()->count())->toBe(1);
    foreach ([route('guestbook.create'), route('public.feedback.show', $fixture['appointment']->ensureFeedbackToken()), route('public.feedback.show', $fixture['visit']->ensureFeedbackToken())] as $url) {
        $response = $this->get($url)->assertOk();
        stageSixAssertPrivate($response->getContent(), $fixture['team']);
    }
    foreach ([route('dashboard'), route('history.index'), route('appointments.visitor.create'), route('appointments.show', $fixture['appointment']), route('visits.show', $fixture['visit']), route('visitor.feedback.index'), route('visitor.feedback.show', $feedback)] as $url) {
        $response = $this->actingAs($user)->get($url)->assertOk();
        $response->assertInertia(fn (Assert $page) => $page->missing('teams')
            ->where('auth.notifications.unread_count', 0)->where('auth.notifications.items', []));
        stageSixAssertPrivate(json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR), $fixture['team']);
    }
    $download = $this->get(route('history.export'))->assertOk()->assertDownload();
    $book = IOFactory::load($download->baseResponse->getFile()->getPathname());
    try {
        $content = json_encode(collect($book->getAllSheets())->map(fn ($sheet) => $sheet->toArray()), JSON_THROW_ON_ERROR);
        expect($content)->toContain($fixture['service']->name);
        stageSixAssertPrivate($content, $fixture['team']);
    } finally {
        $book->disconnectWorksheets();
    }
    app(AppointmentWorkflowService::class)->sendFeedbackEmail($fixture['appointment']);
    $fixture['appointment']->update(['status' => 'Approved', 'scheduled_at' => now()->addDay(), 'visitor_reminder_sent_at' => null, 'staff_reminder_sent_at' => null]);
    expect(app(AppointmentReminderService::class)->sendReminders(Carbon::parse('2026-10-06 03:00:00 UTC'))['visitor_sent'])->toBe(1);
    $visitorMails = Mail::sent(NotificationMail::class, fn (NotificationMail $mail): bool => $mail->hasTo($user->email));
    expect($visitorMails)->toHaveCount(2);
    foreach ($visitorMails as $mail) {
        stageSixAssertPrivate($mail->render(), $fixture['team']);
    }
    expect($user->notifications()->count())->toBe(1);
});
