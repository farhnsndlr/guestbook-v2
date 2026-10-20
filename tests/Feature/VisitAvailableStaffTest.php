<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-10-20 10:00:00', 'Asia/Jakarta'));
    app(RbacService::class)->syncRolesAndPermissions();
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);
    $this->service = Service::factory()->create();
    $this->team = Team::factory()->create();
    $this->team->services()->attach($this->service, ['id' => Str::uuid(), 'is_active' => true]);
    TeamAttendance::factory()->create(['team_id' => $this->team, 'attendance_date' => '2026-09-09', 'status' => 'present']);
});

afterEach(fn () => $this->travelBack());

test('visit form filters present teams by selected date and service using latest name', function () {
    $this->team->update(['name' => 'Nama Terbaru']);
    $this->actingAs($this->admin)->get(route('visits.create', ['visit_date' => '2026-09-09', 'service_id' => $this->service->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('visits/create')
        ->missing('staff')->has('teams', 1)->where('teams.0.id', $this->team->id)->where('teams.0.name', 'Nama Terbaru'));
    foreach ([['visit_date' => '2026-09-10'], ['visit_date' => '2026-09-09', 'service_id' => Service::factory()->create()->id]] as $filters) {
        $this->get(route('visits.create', $filters))->assertInertia(fn (Assert $page) => $page->has('teams', 0));
    }
});

test('backend accepts available service unassigned and rejects unavailable date', function () {
    Storage::fake('assignment-letters');
    $data = ['visitor_id' => Visitor::factory()->create()->id, 'service_id' => $this->service->id,
        'visit_source' => 'Walk-in', 'letter' => UploadedFile::fake()->create('surat.pdf', 10, 'application/pdf')];
    $this->actingAs($this->admin)->post(route('visits.store'), $data + ['visit_date' => '2026-09-09'])->assertRedirect(route('visits.index'));
    expect(Visit::sole())->staff_id->toBeNull()->team_id->toBeNull()->assigned_by->toBeNull()->assigned_at->toBeNull();
    $this->post(route('visits.store'), $data + ['visit_date' => '2026-09-10'])
        ->assertSessionHas('error', 'Layanan kunjungan langsung saat ini tidak tersedia.');
    expect(Visit::count())->toBe(1);
});

test('visit form returns available teams when service is not selected or empty', function () {
    foreach ([null, ''] as $serviceId) {
        $this->actingAs($this->admin)->get(route('visits.create', ['service_id' => $serviceId, 'visit_date' => '2026-09-09']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('visits/create')->missing('staff')->has('teams', 1)->where('serviceId', null));
    }
});
