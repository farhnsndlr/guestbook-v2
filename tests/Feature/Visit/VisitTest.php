<?php

use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\AssignmentLetterService;
use App\Services\RbacService;
use App\Services\TeamManagementService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function visitLetter(): UploadedFile
{
    Storage::fake('assignment-letters');

    return UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf');
}

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-10-20 10:00:00', 'Asia/Jakarta'));
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

afterEach(fn () => $this->travelBack());

function visitSetup(): array
{
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create([
        'staff_id' => $staff->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => StaffAttendanceStatus::Present,
    ]);

    $team = Team::factory()->create();
    $team->services()->attach($service, ['id' => Str::uuid(), 'is_active' => true]);
    app(TeamManagementService::class)->addMember($team, $staff);
    TeamAttendance::factory()->create(['team_id' => $team, 'attendance_date' => now('Asia/Jakarta')->toDateString(), 'status' => 'present']);

    return [$visitor, $staff, $service];
}

test('unauthenticated cannot access visits', function () {
    $this->get(route('visits.index'))->assertRedirect(route('login'));
});

test('front office can create walk-in visit', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();

    $response = $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'institution_name' => 'Universitas X',
        'letter' => visitLetter(),
    ]);

    $response->assertRedirect(route('visits.index'));
    $this->assertDatabaseHas('visits', [
        'visitor_id' => $visitor->id, 'visit_source' => 'Walk-in', 'visit_status' => 'Created',
    ]);
    expect(Visit::first()->logs)->toHaveCount(1);
    expect(Visit::first()->logs->first()->new_status)->toBe('Created');
});

test('front office can create appointment-based visit', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'status' => 'Approved',
    ]);

    $response = $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Appointment', 'appointment_id' => $appointment->id,
        'letter' => visitLetter(),
    ]);

    $response->assertRedirect();
    $visit = Visit::first();
    expect($visit->appointment_id)->toBe($appointment->id);
    expect($visit->visit_source)->toBe('Appointment');
});

test('appointment must be approved to create visit', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Appointment', 'appointment_id' => $appointment->id,
        'letter' => visitLetter(),
    ])->assertSessionHas('error');
});

test('appointment visitor must match visit visitor', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();
    $otherVisitor = Visitor::factory()->create();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $otherVisitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'status' => 'Approved',
    ]);

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Appointment', 'appointment_id' => $appointment->id,
        'letter' => visitLetter(),
    ])->assertSessionHas('error');
});

test('appointment staff must match visit staff', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();
    $otherStaff = Staff::factory()->create(['is_active' => true]);
    $otherStaff->services()->attach($service->id);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $otherStaff->id, 'service_id' => $service->id,
        'status' => 'Approved',
    ]);

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Appointment', 'appointment_id' => $appointment->id,
        'letter' => visitLetter(),
    ])->assertSessionHas('error');
});

test('staff must provide selected service', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();
    $otherService = Service::factory()->create(['is_active' => true]);
    // staff not assigned to otherService

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $otherService->id,
        'visit_source' => 'Walk-in',
        'letter' => visitLetter(),
    ])->assertSessionHas('error');
});

test('administrator can view visit list with filters', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$visitor, $staff, $service] = visitSetup();

    Visit::factory()->walkIn()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id, 'created_at' => today('Asia/Jakarta')]);
    Visit::factory()->walkIn()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id, 'created_at' => today('Asia/Jakarta')->subDay()]);

    $this->actingAs($admin)->get(route('visits.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('visits/index')
            ->where('filters.date', today('Asia/Jakarta')->toDateString())
            ->has('visits.data', 1),
        );

    $this->actingAs($admin)->get(route('visits.index', ['date' => today('Asia/Jakarta')->subDay()->toDateString()]))
        ->assertInertia(fn (Assert $page) => $page->has('visits.data', 1));

    $this->actingAs($admin)->get(route('visits.index', [
        'start_date' => today('Asia/Jakarta')->subDay()->toDateString(),
        'end_date' => today('Asia/Jakarta')->toDateString(),
        'visit_status' => 'Created',
        'service_id' => $service->id,
    ]))->assertInertia(fn (Assert $page) => $page
        ->where('filters.date', '')
        ->where('filters.start_date', today('Asia/Jakarta')->subDay()->toDateString())
        ->where('filters.end_date', today('Asia/Jakarta')->toDateString())
        ->has('visits.data', 2));

    $this->actingAs($admin)->get(route('visits.index', [
        'start_date' => today('Asia/Jakarta')->toDateString(),
        'end_date' => today('Asia/Jakarta')->subDay()->toDateString(),
    ]))->assertSessionHasErrors(['start_date', 'end_date']);
});

test('administrator can soft delete visit', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$visitor, $staff, $service] = visitSetup();

    $visit = Visit::factory()->create(['visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id]);

    $this->actingAs($admin)->delete(route('visits.destroy', $visit))->assertRedirect();
    $this->assertSoftDeleted('visits', ['id' => $visit->id]);
});

// ── Surat Tugas required on visit creation ──

test('visit creation without an assignment letter is rejected', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ])->assertSessionHasErrors('letter');

    expect(Visit::count())->toBe(0);
});

test('walk-in creation does not require a target staff member', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'letter' => visitLetter(),
    ])->assertRedirect(route('visits.index'));

    expect(Visit::sole())->staff_id->toBeNull()->team_id->toBeNull();
});

test('visit creation with an invalid assignment letter is rejected', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'letter' => UploadedFile::fake()->create('surat.txt', 512, 'text/plain'),
    ])->assertSessionHasErrors('letter');

    expect(Visit::count())->toBe(0);
});

test('visit creation rejects an assignment letter above 10 MB without creating a visit', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();

    $this->actingAs($fo)->from(route('visits.create'))->post(route('visits.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'notes' => 'Isian harus tetap tersedia.',
        'letter' => UploadedFile::fake()->create('surat-15mb.pdf', 15 * 1024, 'application/pdf'),
    ])->assertRedirect(route('visits.create'))
        ->assertSessionHasErrors([
            'letter' => 'Ukuran PDF maksimal 10 MB. Pilih file yang lebih kecil.',
        ])
        ->assertSessionHasInput('notes', 'Isian harus tetap tersedia.');

    expect(Visit::count())->toBe(0);
});

test('visit creation accepts an assignment letter at the 10 MB boundary once', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();
    Storage::fake('assignment-letters');
    $payload = [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'letter' => UploadedFile::fake()->create('surat-10mb.pdf', 10 * 1024, 'application/pdf'),
    ];

    $this->actingAs($fo)->post(route('visits.store'), $payload)
        ->assertRedirect(route('visits.index'));

    expect(Visit::count())->toBe(1);
    Storage::disk('assignment-letters')->assertExists(Visit::firstOrFail()->assignmentLetter->file_path);
});

test('visit creation attaches the assignment letter', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'letter' => visitLetter(),
    ])->assertRedirect(route('visits.index'));

    $visit = Visit::first();
    expect($visit->assignmentLetter)->not->toBeNull();
    expect($visit->assignmentLetter->file_name)->toBe('surat-tugas.pdf');
});

test('existing visit edit does not require re-uploading a letter', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$visitor, $staff, $service] = visitSetup();

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    $this->actingAs($admin)->put(route('visits.update', $visit), [
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'notes' => 'Catatan revisi',
    ])->assertRedirect(route('visits.index'));

    expect($visit->fresh()->notes)->toBe('Catatan revisi');
});

test('upload failure rolls back the created visit', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();

    // Simulate a storage-layer failure after the visit row is created.
    $letter = Mockery::mock(AssignmentLetterService::class);
    $letter->shouldReceive('upload')->andThrow(new InvalidArgumentException('Penyimpanan gagal.'));
    $this->app->instance(AssignmentLetterService::class, $letter);

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'letter' => visitLetter(),
    ])->assertSessionHas('error');

    // The visit row must not survive the failed upload.
    expect(Visit::count())->toBe(0);
});

test('visit creation with a valid letter stores the file', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = visitSetup();
    Storage::fake('assignment-letters');

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf'),
    ])->assertRedirect(route('visits.index'));

    $visit = Visit::first();
    expect($visit->assignmentLetter)->not->toBeNull();
    Storage::disk('assignment-letters')->assertExists($visit->assignmentLetter->file_path);
});
