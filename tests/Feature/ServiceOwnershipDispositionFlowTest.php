<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\AppointmentService;
use App\Services\AssignmentValidationService;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use App\Services\ServiceAvailabilityService;
use App\Services\ServiceOwnershipService;
use App\Services\TeamManagementService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    app(RbacService::class)->syncRolesAndPermissions();
    Mail::fake();
    Http::preventStrayRequests();
    Http::fake();
    Notification::fake();

    $this->admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $this->frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    $this->visitor = Visitor::factory()->create();

    $this->service = Service::factory()->create(['name' => 'Layanan Verifikasi Disposisi', 'code' => 'LVD', 'queue_prefix' => 'LVD', 'is_active' => true]);
    $this->handlerTeam = Team::factory()->create(['name' => 'Tim Pengampu Utama', 'code' => 'TPU', 'is_active' => true]);
    $this->foreignTeam = Team::factory()->create(['name' => 'Tim Luar', 'code' => 'TL', 'is_active' => true]);

    $this->handlerTeam->services()->attach($this->service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    TeamAttendance::factory()->create([
        'team_id' => $this->handlerTeam->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $this->leaderStaff = Staff::factory()->create(['name' => 'Ketua Tim PIC', 'email' => 'ketua@example.test', 'is_active' => true]);
    $this->memberStaff = Staff::factory()->create(['name' => 'Anggota Tim PIC', 'email' => 'anggota@example.test', 'is_active' => true]);
    $this->foreignStaff = Staff::factory()->create(['name' => 'Pegawai Luar', 'email' => 'luar@example.test', 'is_active' => true]);

    $teamService = app(TeamManagementService::class);
    $teamService->addMember($this->handlerTeam, $this->leaderStaff);
    $teamService->addMember($this->handlerTeam, $this->memberStaff);
    $teamService->setLeader($this->handlerTeam, $this->leaderStaff);
    $teamService->addMember($this->foreignTeam, $this->foreignStaff);

    app(ServiceOwnershipService::class)->assignOwnerTeam($this->service, $this->handlerTeam, $this->admin);
});

test('service ownership index exposes explicit owner team and verified team leader', function (): void {
    $this->actingAs($this->admin)->get(route('service-ownership.index', ['search' => 'LVD']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('service-ownership/index')
            ->where('services.data.0.name', 'Layanan Verifikasi Disposisi')
            ->where('services.data.0.owner_team.name', 'Tim Pengampu Utama')
            ->where('services.data.0.owner_team.leader.name', 'Ketua Tim PIC')
            ->has('services.data.0.owner_team.staff', 2)
        );
});

test('candidates include members while owner leader is explicit default', function (): void {
    $candidates = app(AssignmentValidationService::class)->candidates($this->service);

    expect($candidates->pluck('id')->all())->toContain($this->leaderStaff->id, $this->memberStaff->id)
        ->and($candidates->pluck('id')->all())->not->toContain($this->foreignStaff->id)
        ->and(app(AssignmentValidationService::class)->defaultCandidate($this->service->fresh(), $candidates)?->id)->toBe($this->leaderStaff->id);
});

test('disposition to foreign team staff is strictly rejected by backend', function (): void {
    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    $response = $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $this->foreignStaff->id,
    ]);

    $response->assertSessionHasErrors('staff_id');
    expect($visit->fresh()->staff_id)->toBeNull();
});

test('fo can dispose ticket to any active member of handler team', function (): void {
    $visit = Visit::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
    ]);

    $response = $this->actingAs($this->frontOffice)->put(route('visits.assignment.update', $visit), [
        'staff_id' => $this->memberStaff->id,
    ]);

    $response->assertSessionHasNoErrors();
    expect($visit->fresh()->staff_id)->toBe($this->memberStaff->id)
        ->and($visit->fresh()->team_id)->toBe($this->handlerTeam->id);
});

test('appointment create form derives candidate staff from service handler unit', function (): void {
    $this->actingAs($this->admin)->get(route('appointments.create', ['service_id' => $this->service->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointments/create')
            ->where('selectedServiceId', $this->service->id)
            ->has('staff', 2)
            ->where('defaultStaffId', $this->leaderStaff->id)
            ->where('staff.0.name', fn (string $name) => in_array($name, ['Ketua Tim PIC', 'Anggota Tim PIC'], true))
        );
});

test('missing or ineligible owner leader never falls back to another member', function (string $condition): void {
    if ($condition === 'inactive') {
        $this->leaderStaff->update(['is_active' => false]);
    } elseif ($condition === 'email') {
        $this->leaderStaff->update(['email' => 'invalid', 'user_id' => null]);
    } elseif ($condition === 'membership') {
        $this->handlerTeam->staff()->updateExistingPivot($this->leaderStaff->id, ['is_active' => false]);
    } elseif ($condition === 'leader') {
        $this->handlerTeam->staff()->updateExistingPivot($this->leaderStaff->id, ['is_leader' => false]);
    } else {
        $this->service->forceFill(['owner_team_id' => null])->save();
    }

    $this->actingAs($this->admin)->get(route('appointments.create', ['service_id' => $this->service->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('defaultStaffId', null)
        ->where('staff', fn ($staff) => collect($staff)->contains('id', $this->memberStaff->id)));
})->with(['inactive', 'email', 'membership', 'leader', 'owner']);

test('owner change changes explicit default while non owner handlers stay eligible', function (): void {
    $this->foreignTeam->services()->attach($this->service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    app(TeamManagementService::class)->setLeader($this->foreignTeam, $this->foreignStaff);
    $validation = app(AssignmentValidationService::class);
    expect($validation->defaultCandidate($this->service->fresh(), $validation->candidates($this->service))?->id)->toBe($this->leaderStaff->id);
    app(ServiceOwnershipService::class)->assignOwnerTeam($this->service, $this->foreignTeam, $this->admin);
    $service = $this->service->fresh();
    expect($validation->defaultCandidate($service, $validation->candidates($service))?->id)->toBe($this->foreignStaff->id)
        ->and($validation->candidates($service)->modelKeys())->toContain($this->memberStaff->id, $this->leaderStaff->id);
});

test('edit candidate reload uses validated selected service', function (string $kind): void {
    $other = Service::factory()->create(['code' => 'LVD-OTHER', 'queue_prefix' => 'LVO', 'is_active' => true]);
    $this->foreignTeam->services()->attach($other->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $meeting = $kind === 'visits'
        ? Visit::factory()->create(['service_id' => $this->service->id, 'staff_id' => $this->memberStaff->id])
        : Appointment::factory()->create(['service_id' => $this->service->id, 'staff_id' => $this->memberStaff->id, 'status' => 'Pending']);
    TeamAttendance::factory()->create(['team_id' => $this->foreignTeam->id, 'attendance_date' => $meeting instanceof Visit ? app(ServiceAvailabilityService::class)->visitOperationalDate($meeting) : now()->toDateString(), 'status' => 'present']);
    $this->actingAs($this->admin)->get(route($kind.'.edit', [$meeting, 'service_id' => $other->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('staff', fn ($staff) => collect($staff)->pluck('id')->all() === [$this->foreignStaff->id])
        ->where('defaultStaffId', null));
    $this->get(route($kind.'.edit', [$meeting, 'service_id' => 'invalid']))->assertSessionHasErrors('service_id');
    expect($meeting->fresh()->staff_id)->toBe($this->memberStaff->id);
})->with(['visits', 'appointments']);

test('legacy null team snapshot cannot accept new pic through ordinary edit', function (string $kind): void {
    $meeting = $kind === 'visits'
        ? Visit::factory()->create(['service_id' => $this->service->id, 'staff_id' => $this->memberStaff->id, 'team_id' => null, 'assigned_at' => null, 'assigned_by' => null])
        : Appointment::factory()->create(['service_id' => $this->service->id, 'staff_id' => $this->memberStaff->id, 'team_id' => null, 'assigned_at' => null, 'assigned_by' => null, 'status' => 'Pending']);
    $before = $meeting->fresh()->getAttributes();
    expect(fn () => app(MeetingAssignmentService::class)->staffForUpdate($meeting, ['staff_id' => $this->foreignStaff->id], $this->admin))
        ->toThrow(ValidationException::class);
    expect(app(MeetingAssignmentService::class)->staffForUpdate($meeting, [], $this->admin))->toBe($this->memberStaff->id)
        ->and($meeting->fresh()->getAttributes())->toBe($before);
})->with(['visits', 'appointments']);

test('appointment create accepts eligible member and schedule change revalidates eligibility', function (): void {
    $data = ['visitor_id' => $this->visitor->id, 'staff_id' => $this->memberStaff->id, 'service_id' => $this->service->id, 'scheduled_at' => now('Asia/Jakarta')->next(Carbon::TUESDAY)->setTime(10, 0)->format('Y-m-d H:i:s')];
    $appointments = app(AppointmentService::class);
    $appointment = $appointments->create($data);
    expect($appointment->staff_id)->toBe($this->memberStaff->id)->and($appointment->team_id)->toBeNull();
    $appointments->update($appointment, ['scheduled_at' => now('Asia/Jakarta')->next(Carbon::TUESDAY)->addWeek()->setTime(10, 0)->format('Y-m-d H:i:s')], $this->admin);
    $this->memberStaff->update(['is_active' => false]);
    expect(fn () => $appointments->update($appointment->fresh(), ['scheduled_at' => now('Asia/Jakarta')->next(Carbon::TUESDAY)->addWeeks(2)->setTime(10, 0)->format('Y-m-d H:i:s')], $this->admin))->toThrow(InvalidArgumentException::class);
    expect(fn () => $appointments->create([...$data, 'staff_id' => $this->foreignStaff->id]))->toThrow(InvalidArgumentException::class);
});

test('appointment endpoint stores eligible PIC and rejects unrelated PIC', function (): void {
    Storage::fake('assignment-letters');
    $data = ['visitor_id' => $this->visitor->id, 'staff_id' => $this->memberStaff->id, 'service_id' => $this->service->id, 'scheduled_at' => now('Asia/Jakarta')->next(Carbon::TUESDAY)->setTime(10, 0)->format('Y-m-d H:i:s'), 'letter' => UploadedFile::fake()->create('letter.pdf', 10, 'application/pdf')];
    $this->actingAs($this->admin)->post(route('appointments.store'), $data)->assertRedirect(route('appointments.index'))->assertSessionHas('success');
    expect(Appointment::where('visitor_id', $this->visitor->id)->sole()->staff_id)->toBe($this->memberStaff->id);
    $this->post(route('appointments.store'), [...$data, 'staff_id' => $this->foreignStaff->id, 'scheduled_at' => now('Asia/Jakarta')->next(Carbon::TUESDAY)->addWeek()->setTime(10, 0)->format('Y-m-d H:i:s')])->assertSessionHas('error');
    expect(Appointment::where('visitor_id', $this->visitor->id)->count())->toBe(1);
});

test('assignment options expose eligible owner leader without assigning automatically', function (): void {
    $appointment = Appointment::factory()->create(['service_id' => $this->service->id, 'staff_id' => null, 'team_id' => null, 'status' => 'Pending']);
    $this->actingAs($this->admin)->getJson(route('appointments.assignment-options', $appointment))
        ->assertOk()->assertJsonPath('default_staff_id', $this->leaderStaff->id);
    expect($appointment->fresh()->staff_id)->toBeNull()->and($appointment->assignmentHistories()->count())->toBe(0);
});

test('ordinary appointment update rejects PIC replacement without changing legacy snapshot', function (): void {
    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id, 'service_id' => $this->service->id,
        'staff_id' => $this->memberStaff->id, 'team_id' => null,
        'assigned_at' => null, 'assigned_by' => null, 'status' => 'Pending',
    ]);
    $before = $appointment->fresh()->getAttributes();
    $this->actingAs($this->admin)->putJson(route('appointments.update', $appointment), [
        'staff_id' => $this->leaderStaff->id,
        'service_id' => $this->service->id,
        'scheduled_at' => now('Asia/Jakarta')->next(Carbon::TUESDAY)->setTime(10, 0)->format('Y-m-d H:i:s'),
    ])->assertUnprocessable()->assertJsonValidationErrors('staff_id')
        ->assertJsonPath('errors.staff_id.0', 'Gunakan penugasan untuk mengubah pegawai penanggung jawab.');
    expect($appointment->fresh()->getAttributes())->toBe($before)
        ->and($appointment->assignmentHistories()->count())->toBe(0);
});

test('visitor history empty staff filter contains no assigned staff identity', function (): void {
    $user = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    $this->visitor->update(['user_id' => $user->id]);
    Appointment::factory()->create([
        'visitor_id' => $this->visitor->id, 'service_id' => $this->service->id,
        'staff_id' => $this->memberStaff->id, 'status' => 'Completed',
    ]);
    $response = $this->actingAs($user)->get(route('history.index'))->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->where('staff', [])
        ->has('history.data', 1)
        ->missing('history.data.0.staff')
        ->missing('history.data.0.staff_name')
        ->missing('history.data.0.staff_id'));
    expect($response->getContent())->not->toContain($this->memberStaff->name)
        ->not->toContain($this->memberStaff->email)
        ->not->toContain($this->memberStaff->id);
});

test('fresh assignment requires reason while stale snapshot cannot replace current assignment', function (): void {
    $visit = Visit::factory()->create(['service_id' => $this->service->id, 'team_id' => null, 'staff_id' => null]);
    $assignments = app(MeetingAssignmentService::class);
    $assignments->assign($visit, $this->handlerTeam, $this->memberStaff, $this->admin);
    expect(fn () => $assignments->assign($visit->fresh(), $this->handlerTeam, $this->leaderStaff, $this->admin))
        ->toThrow(InvalidArgumentException::class, 'Alasan');
    expect(fn () => $assignments->assign($visit, $this->handlerTeam, $this->leaderStaff, $this->admin, 'Replacement'))
        ->toThrow(ValidationException::class, 'Penugasan berubah');
    expect($visit->fresh()->staff_id)->toBe($this->memberStaff->id)
        ->and($visit->assignmentHistories()->count())->toBe(1);
});

test('official reassignment preserves ticket and previous history', function (string $type): void {
    $model = $type === 'visits' ? Visit::class : Appointment::class;
    $meeting = $model::factory()->create(['service_id' => $this->service->id, 'team_id' => null, 'staff_id' => null, 'ticket_number' => 'LVD-01']);
    $route = $meeting instanceof Appointment ? 'appointments.assignment.update' : 'visits.assignment.update';
    $this->actingAs($this->admin)->put(route($route, $meeting), [
        'staff_id' => $this->memberStaff->id,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $first = $meeting->assignmentHistories()->firstOrFail()->getAttributes();
    $this->put(route($route, $meeting), [
        'staff_id' => $this->leaderStaff->id, 'reason' => 'Alih PIC',
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($meeting->fresh()->ticket_number)->toBe('LVD-01')
        ->and($meeting->fresh()->staff_id)->toBe($this->leaderStaff->id)
        ->and($meeting->fresh()->team_id)->toBe($this->handlerTeam->id)
        ->and($meeting->assignmentHistories()->count())->toBe(2)
        ->and($meeting->assignmentHistories()->findOrFail($first['id'])->getAttributes())->toBe($first);
})->with(['visits', 'appointments']);
