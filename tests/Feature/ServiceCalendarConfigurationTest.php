<?php

use App\Enums\GoogleCalendarOutboxOperation;
use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\GoogleCalendarOutboxItem;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visitor;
use App\Services\GoogleCalendar\GoogleCalendarEventPayloadBuilder;
use App\Services\RbacService;
use Database\Seeders\ProductionSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Model::shouldBeStrict(true);
    app(RbacService::class)->syncRolesAndPermissions();
});

test('all active services from production seeder have positive default duration minutes', function () {
    $this->seed(ProductionSeeder::class);

    $services = Service::query()->active()->get();
    expect($services->count())->toBeGreaterThanOrEqual(9);

    $durations = [
        'KORESPONDENSI-PIMPINAN' => 60,
        'UJI-KOMPETENSI' => 60,
        'SERTIFIKASI-DOSEN' => 60,
        'LKD-BKD' => 45,
        'MANAJEMEN-PTK' => 60,
        'PENINGKATAN-KOMPETENSI' => 60,
        'BEASISWA' => 30,
        'PENDANAAN-SARPRAS' => 60,
        'PAK' => 60,
    ];

    foreach ($durations as $code => $expectedDuration) {
        $service = $services->firstWhere('code', $code);
        expect($service)->not->toBeNull("Service [{$code}] must exist")
            ->and($service->default_duration_minutes)->toBe($expectedDuration, "Service [{$code}] duration mismatch");
    }
});

test('appointment approve produces complete calendar snapshot and valid outbox payload start end datetime without skip', function () {
    $this->seed(ProductionSeeder::class);
    Storage::fake('assignment-letters');

    config([
        'google-calendar.enabled' => true,
        'google-calendar.location' => 'Ruang Pelayanan Ditdaya',
        'google-calendar.calendar_id' => 'primary@ditdaya.kemdiktisaintek.go.id',
        'google-calendar.timezone' => 'Asia/Jakarta',
    ]);

    $visitorUser = User::factory()->create(['email' => 'peserta@example.com']);
    $visitorUser->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $visitorUser->id, 'email' => 'peserta@example.com']);

    // Pick regular active service (e.g. UJI-KOMPETENSI: 60 minutes)
    $service = Service::where('code', 'UJI-KOMPETENSI')->first();
    $team = Team::where('code', 'KOMPETENSI')->first();

    $staffUser = User::factory()->create(['email' => 'staf.kompetensi@ditdaya.kemdiktisaintek.go.id']);
    $staffUser->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create([
        'user_id' => $staffUser->id,
        'email' => 'staf.kompetensi@ditdaya.kemdiktisaintek.go.id',
        'is_active' => true,
    ]);
    $team->activeStaff()->attach($staff->id, ['id' => (string) Str::uuid(), 'is_active' => true, 'joined_at' => now()]);
    $staff->services()->attach($service->id);

    $scheduledAt = '2026-10-20 10:00:00';
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'team_id' => $team->id,
        'staff_id' => $staff->id,
        'scheduled_at' => $scheduledAt,
        'original_scheduled_at' => $scheduledAt,
        'status' => 'Pending',
    ]);

    $path = 'letters/surat-tugas.pdf';
    Storage::disk('assignment-letters')->put($path, 'sample pdf content');
    $appointment->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 150,
    ]);

    $admin = User::first();
    $this->actingAs($admin)->post(route('appointments.approve', $appointment));

    $appointment->refresh();

    // 1. Verify appointment approved
    expect($appointment->status)->toBe('Approved');

    // 2. Verify complete calendar snapshot
    expect($appointment->calendar_snapshotted_at)->not->toBeNull()
        ->and($appointment->calendar_duration_minutes)->toBe(60)
        ->and($appointment->calendar_ends_at)->not->toBeNull()
        ->and($appointment->calendar_ends_at->equalTo($appointment->scheduled_at->copy()->addMinutes(60)))->toBeTrue()
        ->and($appointment->calendar_location)->toBe(GoogleCalendarEventPayloadBuilder::DEFAULT_LOCATION)
        ->and($appointment->calendarSummary()['location'])->toBe($appointment->calendar_location)
        ->and($appointment->getRawOriginal('calendar_attendee_email'))->toBe('peserta@example.com')
        ->and($appointment->isCalendarReady())->toBeTrue();

    // 3. Verify GoogleCalendarOutboxItem exists without being skipped
    $outbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->first();
    expect($outbox)->not->toBeNull()
        ->and($outbox->operation)->toBe(GoogleCalendarOutboxOperation::Upsert);

    // 4. Verify payload contains valid start & end datetime
    $payloadBuilder = app(GoogleCalendarEventPayloadBuilder::class);
    $payload = $payloadBuilder->build($appointment);

    expect($payload)->toHaveKeys(['start', 'end', 'attendees', 'location', 'summary'])
        ->and($payload['location'])->toBe('Gedung D Lantai 5, Jalan Jenderal Sudirman Pintu Satu, Senayan, Jakarta Pusat 10270')
        ->and($payload['start']['dateTime'])->toBe($appointment->scheduled_at->toIso8601String())
        ->and($payload['end']['dateTime'])->toBe($appointment->calendar_ends_at->toIso8601String());

    $attendeeEmails = collect($payload['attendees'])->pluck('email')->all();
    expect($attendeeEmails)->toContain('staf.kompetensi@ditdaya.kemdiktisaintek.go.id')
        ->and($attendeeEmails)->not->toContain('peserta@example.com');
});
