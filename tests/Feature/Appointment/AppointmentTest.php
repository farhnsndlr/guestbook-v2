<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\ServiceHour;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AssignmentLetterService;
use App\Services\RbacService;
use App\Services\TeamManagementService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

function createAppointmentData(): array
{
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    $team = presentServiceTeam($service);
    app(TeamManagementService::class)->addMember($team, $staff);

    return [$visitor, $staff, $service];
}

function validAppointmentDate(): string
{
    return now()->next(Carbon::TUESDAY)->setTime(10, 0)->format('Y-m-d\TH:i');
}

test('unauthenticated users cannot access appointments', function () {
    $response = $this->get(route('appointments.index'));
    $response->assertRedirect(route('login'));
});

test('front office can create appointment for any visitor', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    [$visitor, $staff, $service] = createAppointmentData();

    $response = $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => validAppointmentDate(),
        'purpose' => 'Konsultasi program',
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf'),
    ]);

    $response->assertRedirect(route('appointments.index'));
    $response->assertSessionHas('success');

    expect(Appointment::where('visitor_id', $visitor->id)->exists())->toBeTrue();
    expect(Appointment::first()->status)->toBe('Pending');
});

test('registered visitor can create their own appointment', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);
    $service = Service::factory()->create(['is_active' => true]);
    Storage::fake('assignment-letters');

    $response = $this->actingAs($user)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => validAppointmentDate(),
        'purpose' => 'Audiensi pimpinan',
        'description' => 'Membahas rencana kerja sama.',
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf'),
    ]);

    $response->assertRedirect(route('appointments.index'));
    $response->assertSessionHas('success');

    $appointment = Appointment::sole();
    expect($appointment->visitor_id)->toBe($visitor->id)
        ->and($appointment->staff_id)->toBeNull()
        ->and($appointment->service_id)->toBe($service->id)
        ->and($appointment->purpose)->toBe('Audiensi pimpinan')
        ->and($appointment->description)->toBe('Membahas rencana kerja sama.')
        ->and($appointment->status)->toBe('Pending')
        ->and($appointment->assignmentLetter)->not->toBeNull();

    Storage::disk('assignment-letters')->assertExists($appointment->assignmentLetter->file_path);
});

test('registered visitor can load the appointment creation page', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);
    $service = Service::factory()->create(['is_active' => true]);
    $this->actingAs($user)
        ->get(route('appointments.visitor.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointments/visitor/create')
            ->where('visitor.id', $visitor->id)
            ->where('services', fn ($services) => collect($services)->contains('id', $service->id))
            ->has('isUnavailable')
            ->has('scheduleSummary')
            ->missing('staff')
        );
});

test('appointment creation page is available during service break time', function () {
    Carbon::setTestNow(Carbon::parse('2026-04-06 12:30:00', 'Asia/Jakarta')); // Monday 12:30 WIB
    ServiceHour::query()->updateOrCreate(
        ['day_of_week' => 1],
        [
            'day_name' => 'Senin',
            'open_time' => '08:00',
            'close_time' => '16:00',
            'is_active' => true,
        ]
    );

    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);
    Service::factory()->create(['is_active' => true]);

    $this->actingAs($user)
        ->get(route('appointments.visitor.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointments/visitor/create')
            ->where('isUnavailable', false)
            ->where('isBreak', false)
        );

    Carbon::setTestNow();
});

test('appointment creation page is available outside operational service hours', function () {
    Carbon::setTestNow(Carbon::parse('2026-04-06 19:30:00', 'Asia/Jakarta')); // Monday 19:30 WIB
    ServiceHour::query()->updateOrCreate(
        ['day_of_week' => 1],
        [
            'day_name' => 'Senin',
            'open_time' => '08:00',
            'close_time' => '16:00',
            'is_active' => true,
        ]
    );

    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);
    Service::factory()->create(['is_active' => true]);

    $this->actingAs($user)
        ->get(route('appointments.visitor.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointments/visitor/create')
            ->where('isUnavailable', false)
            ->where('isClosed', false)
        );

    Carbon::setTestNow();
});

test('scheduled date must be in the future', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    [$visitor, $staff, $service] = createAppointmentData();

    $response = $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->subDay()->format('Y-m-d\TH:i'),
    ]);

    $response->assertSessionHasErrors('scheduled_at');
});

test('staff must be active to receive appointment', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $staff->update(['is_active' => false]);

    $response = $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => validAppointmentDate(),
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf'),
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error');
    expect(Appointment::count())->toBe(0);
});

test('staff must provide the selected service', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $otherService = Service::factory()->create(['is_active' => true]);
    // staff not assigned to otherService

    $response = $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $otherService->id,
        'scheduled_at' => validAppointmentDate(),
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf'),
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error');
    expect(Appointment::count())->toBe(0);
});

test('administrator can view appointment list with filters', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$visitor, $staff, $service] = createAppointmentData();

    $pendingAppointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'scheduled_at' => today('Asia/Jakarta')->setHour(12), 'status' => 'Pending',
    ]);
    $approvedAppointment = Appointment::factory()->approved()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'scheduled_at' => today('Asia/Jakarta')->addDays(2)->setHour(12),
    ]);

    $response = $this->actingAs($admin)->get(route('appointments.index'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('appointments/index')
        ->where('filters.date', today('Asia/Jakarta')->toDateString())
        ->has('appointments.data', 1),
    );

    $date = today('Asia/Jakarta')->toDateString();
    $filtered = $this->actingAs($admin)->get(route('appointments.index', ['date' => $date, 'status' => 'Pending']));
    $filtered->assertOk();
    $filtered->assertInertia(fn (Assert $page) => $page->has('appointments.data', 1));

    $this->actingAs($admin)->get(route('appointments.index', [
        'start_date' => today('Asia/Jakarta')->toDateString(),
        'end_date' => today('Asia/Jakarta')->addDays(3)->toDateString(),
        'status' => 'Pending',
        'service_id' => $service->id,
    ]))->assertInertia(fn (Assert $page) => $page
        ->where('filters.date', '')
        ->where('filters.start_date', today('Asia/Jakarta')->toDateString())
        ->where('filters.end_date', today('Asia/Jakarta')->addDays(3)->toDateString())
        ->has('appointments.data', 1));

    $this->actingAs($admin)->get(route('appointments.index', [
        'start_date' => now()->addDays(2)->toDateString(),
        'end_date' => now()->addDay()->toDateString(),
    ]))->assertSessionHasErrors(['start_date', 'end_date']);
});

test('administrator can update an appointment', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3),
    ]);

    $response = $this->actingAs($admin)->put(route('appointments.update', $appointment), [
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => validAppointmentDate(),
    ]);

    $response->assertRedirect(route('appointments.index'));
    $appointment->refresh();
    expect($appointment->staff_id)->toBe($staff->id)
        ->and($appointment->scheduled_at->equalTo(validAppointmentDate()))->toBeTrue()
        ->and($appointment->assignmentHistories()->count())->toBe(0);
});

test('administrator can soft delete an appointment', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
    ]);

    $response = $this->actingAs($admin)->delete(route('appointments.destroy', $appointment));
    $response->assertRedirect(route('appointments.index'));
    $this->assertSoftDeleted('appointments', ['id' => $appointment->id]);
});

test('staff role cannot create appointments', function () {
    $roles = [RoleName::STAFF];
    [$visitor, $staff, $service] = createAppointmentData();

    foreach ($roles as $role) {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $this->actingAs($user)->post(route('appointments.store'), [
            'visitor_id' => $visitor->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertForbidden();
    }
});

test('registered visitor sees visitor specific detail page for their own appointment', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $visitor->update(['user_id' => $user->id]);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3),
    ]);

    $response = $this->actingAs($user)->get(route('appointments.show', $appointment));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('appointments/visitor/show')
        ->where('appointment.id', $appointment->id)
        ->has('appointment.service')
        ->missing('appointment.staff')
        ->missing('appointment.staff_id')
    );
});

test('registered visitor detail exposes public service result without internal fields', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $visitor->update(['user_id' => $user->id]);
    $recorder = User::factory()->create();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Completed',
        'meeting_result' => 'Permohonan disetujui.',
        'follow_up' => 'Ambil dokumen pada loket layanan.',
        'follow_up_status' => 'Perlu Tindak Lanjut',
        'result_recorded_at' => now(),
        'result_recorded_by' => $recorder->id,
        'feedback_token' => 'sensitive-feedback-token',
    ]);

    $this->actingAs($user)->get(route('appointments.show', $appointment))->assertInertia(fn (Assert $page) => $page
        ->component('appointments/visitor/show')
        ->where('appointment.meeting_result', 'Permohonan disetujui.')
        ->where('appointment.follow_up', 'Ambil dokumen pada loket layanan.')
        ->where('appointment.follow_up_status', 'Perlu Tindak Lanjut')
        ->missing('appointment.result_recorder')
        ->missing('appointment.feedback_token')
        ->missing('appointment.result_recorded_by')
        ->missing('appointment.visitor')
        ->missing('appointment.assignment_letter.file_path')
    );
});

test('registered visitor detail handles empty public result', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $visitor->update(['user_id' => $user->id]);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'meeting_result' => null,
        'follow_up' => null,
        'follow_up_status' => null,
    ]);

    $this->actingAs($user)->get(route('appointments.show', $appointment))->assertInertia(fn (Assert $page) => $page
        ->where('appointment.meeting_result', null)
        ->where('appointment.follow_up', null)
        ->where('appointment.follow_up_status', null)
        ->where('appointment.timeline', [])
    );
});

test('registered visitor cannot view another visitors appointment', function () {
    $userA = User::factory()->create();
    $userA->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitorA = Visitor::factory()->create(['user_id' => $userA->id]);

    $userB = User::factory()->create();
    $userB->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitorB = Visitor::factory()->create(['user_id' => $userB->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $appointmentB = Appointment::factory()->create([
        'visitor_id' => $visitorB->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3),
    ]);

    $response = $this->actingAs($userA)->get(route('appointments.show', $appointmentB));
    $response->assertForbidden();
});

test('admin sees standard admin detail page', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$visitor, $staff, $service] = createAppointmentData();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3),
    ]);

    $response = $this->actingAs($admin)->get(route('appointments.show', $appointment));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('appointments/show')
        ->where('appointment.id', $appointment->id)
    );
});

test('registered visitor cannot reschedule their own pending appointment', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $visitor->update(['user_id' => $user->id]);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3),
        'status' => 'Pending',
    ]);

    $newSchedule = now()->addDays(5)->format('Y-m-d\TH:i');

    // Reschedule is an administrative review action; ownership alone does not
    // grant a Registered Visitor the ability to invoke it.
    $response = $this->actingAs($user)->post(route('appointments.reschedule', $appointment), [
        'scheduled_at' => $newSchedule,
        'remarks' => 'Berhalangan hadir besok',
    ]);

    $response->assertForbidden();
    $appointment->refresh();
    expect($appointment->status)->toBe('Pending');
    expect($appointment->logs()->count())->toBe(0);
});

test('registered visitor can update their own pending appointment', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $visitor->update(['user_id' => $user->id]);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3),
        'status' => 'Pending',
    ]);

    $newSchedule = validAppointmentDate();
    $response = $this->actingAs($user)->put(route('appointments.update', $appointment), [
        'service_id' => $service->id,
        'scheduled_at' => $newSchedule,
        'purpose' => 'Konsultasi lanjutan',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');
    $appointment->refresh();
    expect($appointment->scheduled_at->format('Y-m-d\TH:i'))->toBe($newSchedule);
    expect($appointment->purpose)->toBe('Konsultasi lanjutan');
    expect($appointment->logs()->count())->toBe(0);
});

test('registered visitor cannot update their own non-pending appointment', function (string $status) {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $visitor->update(['user_id' => $user->id]);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3),
        'status' => $status,
    ]);

    $response = $this->actingAs($user)->put(route('appointments.update', $appointment), [
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
    ]);

    $response->assertForbidden();
    $appointment->refresh();
    expect($appointment->status)->toBe($status);
})->with(['Approved', 'Rejected', 'Cancelled', 'No Show']);

test('registered visitor cannot update another visitors appointment', function () {
    $userA = User::factory()->create();
    $userA->assignRole(RoleName::REGISTERED_VISITOR->value);
    [$visitorA, $staff, $service] = createAppointmentData();
    $visitorA->update(['user_id' => $userA->id]);

    $appointmentB = Appointment::factory()->create([
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3),
        'status' => 'Pending',
    ]);

    $response = $this->actingAs($userA)->put(route('appointments.update', $appointmentB), [
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
    ]);

    $response->assertForbidden();
});

test('registered visitor cannot delete another visitors appointment', function () {
    $userA = User::factory()->create();
    $userA->assignRole(RoleName::REGISTERED_VISITOR->value);
    [$visitorA, $staff, $service] = createAppointmentData();
    $visitorA->update(['user_id' => $userA->id]);

    $appointmentB = Appointment::factory()->create([
        'visitor_id' => Visitor::factory()->create()->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3),
        'status' => 'Pending',
    ]);

    $this->actingAs($userA)->delete(route('appointments.destroy', $appointmentB))->assertForbidden();
    $this->assertDatabaseHas('appointments', ['id' => $appointmentB->id]);
});

test('registered visitor cannot reschedule another visitors appointment', function () {
    $userA = User::factory()->create();
    $userA->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitorA = Visitor::factory()->create(['user_id' => $userA->id]);

    $userB = User::factory()->create();
    $userB->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitorB = Visitor::factory()->create(['user_id' => $userB->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $appointmentB = Appointment::factory()->create([
        'visitor_id' => $visitorB->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3),
        'status' => 'Pending',
    ]);

    $response = $this->actingAs($userA)->post(route('appointments.reschedule', $appointmentB), [
        'scheduled_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
    ]);

    $response->assertForbidden();
});

test('registered visitor can cancel their own pending appointment', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    [$visitor, $staff, $service] = createAppointmentData();
    $visitor->update(['user_id' => $user->id]);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3),
        'status' => 'Pending',
    ]);

    $response = $this->actingAs($user)->post(route('appointments.cancel', $appointment));

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $appointment->refresh();

    expect($appointment->status)->toBe('Cancelled');
    expect($appointment->logs()->count())->toBe(1);
    expect($appointment->logs()->first()->new_status)->toBe('Cancelled');
});

test('registered visitor cannot cancel another visitors appointment', function () {
    $userA = User::factory()->create();
    $userA->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitorA = Visitor::factory()->create(['user_id' => $userA->id]);

    $userB = User::factory()->create();
    $userB->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitorB = Visitor::factory()->create(['user_id' => $userB->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $appointmentB = Appointment::factory()->create([
        'visitor_id' => $visitorB->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3),
        'status' => 'Pending',
    ]);

    $response = $this->actingAs($userA)->post(route('appointments.cancel', $appointmentB));

    $response->assertForbidden();
});

test('visitor dashboard only shows their own appointments', function () {
    $userA = User::factory()->create();
    $userA->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitorA = Visitor::factory()->create(['user_id' => $userA->id]);

    $userB = User::factory()->create();
    $userB->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitorB = Visitor::factory()->create(['user_id' => $userB->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    Appointment::factory()->create([
        'visitor_id' => $visitorA->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'scheduled_at' => now()->addDay(), 'purpose' => 'Appointment A',
    ]);
    Appointment::factory()->create([
        'visitor_id' => $visitorB->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'scheduled_at' => now()->addDays(2), 'purpose' => 'Appointment B',
    ]);

    $response = $this->actingAs($userA)->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->has('latestAppointments', 1)
        ->where('latestAppointments.0.purpose', 'Appointment A')
    );
});

test('visitor appointment list only shows their own appointments', function () {
    $userA = User::factory()->create();
    $userA->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitorA = Visitor::factory()->create(['user_id' => $userA->id]);

    $userB = User::factory()->create();
    $userB->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitorB = Visitor::factory()->create(['user_id' => $userB->id]);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    Appointment::factory()->create([
        'visitor_id' => $visitorA->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'scheduled_at' => now()->addDay(), 'purpose' => 'Visitor A Appointment',
    ]);
    Appointment::factory()->create([
        'visitor_id' => $visitorB->id, 'staff_id' => $staff->id, 'service_id' => $service->id,
        'scheduled_at' => now()->addDays(2), 'purpose' => 'Visitor B Appointment',
    ]);

    $response = $this->actingAs($userA)->get(route('appointments.index'));

    $response->assertRedirect(route('history.index', ['type' => 'appointment']));
});

// ── Surat Tugas required on appointment creation ──

test('appointment creation without an assignment letter is rejected', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = createAppointmentData();

    $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
    ])->assertSessionHasErrors('letter');

    expect(Appointment::count())->toBe(0);
});

test('appointment creation with an invalid assignment letter is rejected', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = createAppointmentData();

    $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
        'letter' => UploadedFile::fake()->create('surat.txt', 512, 'text/plain'),
    ])->assertSessionHasErrors('letter');

    expect(Appointment::count())->toBe(0);
});

test('appointment creation attaches the assignment letter', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = createAppointmentData();
    Storage::fake('assignment-letters');

    $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => validAppointmentDate(),
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf'),
    ])->assertRedirect(route('appointments.index'));

    $appointment = Appointment::first();
    expect($appointment->assignmentLetter)->not->toBeNull();
    expect($appointment->assignmentLetter->file_name)->toBe('surat-tugas.pdf');
});

test('existing appointment edit does not require re-uploading a letter', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$visitor, $staff, $service] = createAppointmentData();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(3),
        'status' => 'Pending',
    ]);

    $this->actingAs($admin)->put(route('appointments.update', $appointment), [
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => validAppointmentDate(),
    ])->assertRedirect(route('appointments.index'));

    expect($appointment->fresh()->staff_id)->toBe($staff->id)
        ->and($appointment->fresh()->scheduled_at->equalTo(validAppointmentDate()))->toBeTrue()
        ->and($appointment->assignmentHistories()->count())->toBe(0);
});

test('upload failure rolls back the created appointment', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = createAppointmentData();

    // Simulate a storage-layer failure after the appointment row is created.
    $letter = Mockery::mock(AssignmentLetterService::class);
    $letter->shouldReceive('upload')->andThrow(new InvalidArgumentException('Penyimpanan gagal.'));
    $this->app->instance(AssignmentLetterService::class, $letter);

    $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => validAppointmentDate(),
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf'),
    ])->assertSessionHas('error');

    // The appointment row must not survive the failed upload.
    expect(Appointment::count())->toBe(0);
});

test('appointment creation with a valid letter stores the file', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = createAppointmentData();
    Storage::fake('assignment-letters');

    $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => validAppointmentDate(),
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf'),
    ])->assertRedirect(route('appointments.index'));

    $appointment = Appointment::first();
    expect($appointment->assignmentLetter)->not->toBeNull();
    Storage::disk('assignment-letters')->assertExists($appointment->assignmentLetter->file_path);
});

test('appointment cannot be scheduled on Friday, Saturday, or Sunday', function (int $carbonDay) {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = createAppointmentData();

    $invalidDate = now()->next($carbonDay)->setTime(10, 0)->format('Y-m-d\TH:i');

    $response = $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => $invalidDate,
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf'),
    ]);

    $response->assertSessionHasErrors([
        'scheduled_at' => 'Pertemuan hanya dapat dijadwalkan pada hari Senin–Kamis.',
    ]);
    expect(Appointment::count())->toBe(0);
})->with([
    Carbon::FRIDAY,
    Carbon::SATURDAY,
    Carbon::SUNDAY,
]);

test('appointment cannot be updated to Friday, Saturday, or Sunday', function (int $carbonDay) {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    [$visitor, $staff, $service] = createAppointmentData();

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->next(Carbon::MONDAY)->setTime(10, 0),
        'status' => 'Pending',
    ]);

    $invalidDate = now()->next($carbonDay)->setTime(10, 0)->format('Y-m-d\TH:i');

    $response = $this->actingAs($admin)->put(route('appointments.update', $appointment), [
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => $invalidDate,
    ]);

    $response->assertSessionHasErrors([
        'scheduled_at' => 'Pertemuan hanya dapat dijadwalkan pada hari Senin–Kamis.',
    ]);
})->with([
    Carbon::FRIDAY,
    Carbon::SATURDAY,
    Carbon::SUNDAY,
]);

test('appointment can be scheduled on Monday, Tuesday, Wednesday, and Thursday', function (int $carbonDay) {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);
    [$visitor, $staff, $service] = createAppointmentData();

    $validDate = now()->next($carbonDay)->setTime(10, 0)->format('Y-m-d\TH:i');

    $response = $this->actingAs($frontOffice)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => $validDate,
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf'),
    ]);

    $response->assertSessionHas('success');
    expect(Appointment::count())->toBe(1);
})->with([
    Carbon::MONDAY,
    Carbon::TUESDAY,
    Carbon::WEDNESDAY,
    Carbon::THURSDAY,
]);
