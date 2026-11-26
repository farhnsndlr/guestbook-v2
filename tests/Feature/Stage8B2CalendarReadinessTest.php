<?php

use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AppointmentWorkflowService;
use App\Services\GoogleCalendar\GoogleCalendarEventPayloadBuilder;
use App\Services\RbacService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    Storage::fake('assignment-letters');
    Appointment::created(function (Appointment $appointment): void {
        $file = UploadedFile::fake()->create('surat-tugas.pdf', 1, 'application/pdf');
        $path = $file->store('letters', 'assignment-letters');
        $appointment->assignmentLetter()->create(['file_path' => $path, 'file_name' => 'surat-tugas.pdf', 'file_size' => $file->getSize()]);
        $team = presentServiceTeam($appointment->service);
        if ($appointment->service->workflow_type === ServiceWorkflowType::LeadershipCorrespondence) {
            $team->update(['code' => 'SEKPRI']);
        }
    });
    app(RbacService::class)->syncRolesAndPermissions();
});

test('service duration is nullable and validated through service requests', function () {
    $service = Service::factory()->create(['default_duration_minutes' => null]);

    expect($service->default_duration_minutes)->toBeNull();

    $administrator = User::factory()->create();
    $administrator->assignRole(RoleName::ADMINISTRATOR->value);
    $this->actingAs($administrator)
        ->put(route('services.update', $service), [
            'code' => $service->code,
            'name' => $service->name,
            'description' => $service->description,
            'default_duration_minutes' => 45,
            'is_active' => true,
        ])->assertRedirect();

    expect($service->fresh()->default_duration_minutes)->toBe(45);

    foreach ([0 => 'minimal 1 menit', 'abc' => 'bilangan bulat', '' => null] as $duration => $message) {
        $response = $this->actingAs($administrator)
            ->put(route('services.update', $service), [
                'code' => $service->code,
                'name' => $service->name,
                'default_duration_minutes' => $duration,
                'is_active' => true,
            ]);

        if ($message === null) {
            $response->assertSessionDoesntHaveErrors('default_duration_minutes');
        } else {
            $response->assertSessionHasErrors('default_duration_minutes');
            expect(session('errors')->first('default_duration_minutes'))->toContain($message);
        }
    }

    $unauthorized = User::factory()->create();
    $this->actingAs($unauthorized)->put(route('services.update', $service), [
        'code' => $service->code,
        'name' => $service->name,
        'default_duration_minutes' => 90,
        'is_active' => true,
    ])->assertForbidden();
});

test('approval atomically snapshots local calendar readiness using canonical visitor email', function () {
    config()->set('google-calendar.location', 'Ruang Rapat A');
    $service = Service::factory()->create(['default_duration_minutes' => 30]);
    $visitor = Visitor::factory()->create(['email' => 'VISITOR@EXAMPLE.COM']);
    $staff = Staff::factory()->create();
    $staff->services()->attach($service);
    $appointment = Appointment::factory()->for($service)->for($visitor)->for($staff)->create([
        'scheduled_at' => '2026-10-10 09:00:00',
    ]);

    app(AppointmentWorkflowService::class)->approve($appointment);

    $appointment->refresh();
    expect($appointment->status)->toBe('Approved')
        ->and($appointment->calendar_duration_minutes)->toBe(30)
        ->and($appointment->calendar_ends_at->format('Y-m-d H:i:s'))->toBe('2026-10-10 09:30:00')
        ->and($appointment->calendar_location)->toBe(GoogleCalendarEventPayloadBuilder::DEFAULT_LOCATION)
        ->and($appointment->calendarSummary()['location'])->toBe($appointment->calendar_location)
        ->and($appointment->getRawOriginal('calendar_attendee_email'))->toBe('visitor@example.com')
        ->and($appointment->calendar_snapshotted_at)->not->toBeNull()
        ->and($appointment->isCalendarReady())->toBeTrue()
        ->and($appointment->toArray())->not->toHaveKey('calendar_attendee_email');
});

test('approval succeeds but remains locally blocked when snapshot requirements are missing', function () {
    $service = Service::factory()->create(['default_duration_minutes' => null]);
    $staff = Staff::factory()->create();
    $staff->services()->attach($service);
    $appointment = Appointment::factory()
        ->for($service)
        ->for($staff)
        ->for(Visitor::factory()->state(['email' => null, 'user_id' => null]))
        ->create();

    app(AppointmentWorkflowService::class)->approve($appointment);

    expect($appointment->fresh()->status)->toBe('Approved')
        ->and($appointment->fresh()->isCalendarReady())->toBeFalse()
        ->and($appointment->fresh()->calendar_snapshotted_at)->not->toBeNull()
        ->and($appointment->fresh()->calendarSummary()['missing_reasons'])->toContain(
            'Durasi rencana janji temu belum tersedia.',
            'Email peserta belum tersedia atau tidak valid.',
        );
});

test('leadership correspondence appointments are calendar eligible even without director email while keeping correspondence relation intact', function () {
    $service = Service::factory()->create([
        'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
        'default_duration_minutes' => 30,
    ]);
    $staff = Staff::factory()->create();
    $staff->services()->attach($service);
    $appointment = Appointment::factory()->for($service)->for($staff)->create();

    expect($appointment->leadershipCorrespondence)->not->toBeNull();

    app(AppointmentWorkflowService::class)->approve($appointment);

    $appointment->refresh()->load('service');
    expect($appointment->isCalendarEligible())->toBeTrue()
        ->and($appointment->isCalendarReady())->toBeTrue()
        ->and($appointment->calendar_snapshotted_at)->not->toBeNull()
        ->and($appointment->leadershipCorrespondence)->not->toBeNull();
});

test('invalid resolver email is safely recorded as missing', function () {
    config()->set('google-calendar.location', 'Ruang Rapat A');
    $service = Service::factory()->create(['default_duration_minutes' => 30]);
    $visitor = Visitor::factory()->create(['email' => 'not-an-email']);
    $staff = Staff::factory()->create();
    $staff->services()->attach($service);
    $appointment = Appointment::factory()->for($service)->for($visitor)->for($staff)->create();

    app(AppointmentWorkflowService::class)->approve($appointment);

    expect($appointment->fresh()->getRawOriginal('calendar_attendee_email'))->toBeNull()
        ->and($appointment->fresh()->calendar_snapshotted_at)->not->toBeNull()
        ->and($appointment->fresh()->isCalendarReady())->toBeFalse();
});

test('snapshot stays immutable after source edits', function () {
    config()->set('google-calendar.location', 'Lokasi Awal');
    $service = Service::factory()->create(['default_duration_minutes' => 30]);
    $visitor = Visitor::factory()->create(['email' => 'awal@example.com']);
    $staff = Staff::factory()->create();
    $staff->services()->attach($service);
    $appointment = Appointment::factory()->for($service)->for($visitor)->for($staff)->create();

    app(AppointmentWorkflowService::class)->approve($appointment);
    $snapshotKeys = [
        'calendar_duration_minutes', 'calendar_ends_at', 'calendar_location',
        'calendar_attendee_email', 'calendar_snapshotted_at',
    ];
    $snapshot = $appointment->fresh()->getRawOriginal();
    $snapshot = array_intersect_key($snapshot, array_flip($snapshotKeys));

    $service->update(['default_duration_minutes' => 90]);
    $visitor->update(['email' => 'baru@example.com']);
    config()->set('google-calendar.location', 'Lokasi Baru');

    $current = $appointment->fresh()->getRawOriginal();
    expect(array_intersect_key($current, array_flip($snapshotKeys)))->toBe($snapshot);
});

test('correspondence approval alone does not create appointment snapshot', function () {
    $service = Service::factory()->create([
        'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
        'default_duration_minutes' => 30,
    ]);
    $appointment = Appointment::factory()->for($service)->create();

    expect($appointment->leadershipCorrespondence)->not->toBeNull()
        ->and($appointment->calendar_snapshotted_at)->toBeNull()
        ->and($appointment->calendarSummary()['missing_reasons'])->toBe([
            'Durasi rencana janji temu belum tersedia.',
            'Lokasi kalender belum tersedia.',
        ]);
});

test('legacy records remain readable without a snapshot', function () {
    $appointment = Appointment::factory()->create();

    expect($appointment->calendarSummary())
        ->toHaveKeys(['ready', 'summary', 'missing_reasons', 'starts_at', 'ends_at', 'duration_minutes', 'location'])
        ->and($appointment->calendarSummary()['ready'])->toBeFalse();
});

test('reschedule recomputes snapshot end while preserving snapshot fields', function () {
    $appointment = Appointment::factory()->create([
        'calendar_duration_minutes' => 60,
        'calendar_ends_at' => '2026-10-10 10:00:00',
        'calendar_location' => 'Ruang Tetap',
        'calendar_attendee_email' => 'snapshot@example.com',
        'calendar_snapshotted_at' => now(),
    ]);

    app(AppointmentWorkflowService::class)->reschedule($appointment, '2026-10-12 13:15:00');

    $appointment->refresh();
    expect($appointment->calendar_ends_at->format('Y-m-d H:i:s'))->toBe('2026-10-12 14:15:00')
        ->and($appointment->calendar_location)->toBe('Ruang Tetap')
        ->and($appointment->getRawOriginal('calendar_attendee_email'))->toBe('snapshot@example.com')
        ->and($appointment->calendar_snapshotted_at)->not->toBeNull();

    Http::assertNothingSent();
    Mail::assertNothingSent();
});
