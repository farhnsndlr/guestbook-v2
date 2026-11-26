<?php

use App\Enums\GoogleCalendarOutboxOperation;
use App\Enums\GoogleCalendarSyncStatus;
use App\Enums\RoleName;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use App\Models\AppointmentGoogleCalendarMapping;
use App\Models\GoogleCalendarOutboxItem;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AssignmentValidationService;
use App\Services\GoogleCalendar\GoogleCalendarEventId;
use App\Services\GoogleCalendar\GoogleCalendarGateway;
use App\Services\GoogleCalendar\GoogleCalendarGatewayResult;
use App\Services\GoogleCalendar\GoogleCalendarOutboxWorker;
use App\Services\RbacService;
use Database\Seeders\LeadershipServiceSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    config([
        'google-calendar.enabled' => true,
        'google-calendar.calendar_id' => 'sekretariat@ditdaya.kemdiktisaintek.go.id',
        'google-calendar.organizer_email' => 'sekretariat@ditdaya.kemdiktisaintek.go.id',
    ]);

    Storage::fake('assignment-letters');
    Mail::fake();

    $this->seed([
        PermissionSeeder::class,
        RoleSeeder::class,
        RolePermissionSeeder::class,
        LeadershipServiceSeeder::class,
    ]);
    app(RbacService::class)->syncRolesAndPermissions();

    $this->service = Service::where('code', 'KORESPONDENSI-PIMPINAN')->sole();
    $this->teamSekpri = Team::where('code', 'SEKPRI')->sole();

    $this->admin = User::factory()->create(['email_verified_at' => now()])
        ->assignRole(RoleName::ADMINISTRATOR->value);

    $this->visitorUser = User::factory()->create([
        'name' => 'Pemohon Pengujian',
        'email' => 'pemohon.uji@kampus.ac.id',
        'email_verified_at' => now(),
    ])->assignRole(RoleName::REGISTERED_VISITOR->value);

    $this->visitor = Visitor::factory()->create([
        'user_id' => $this->visitorUser->id,
        'name' => 'Pemohon Pengujian',
        'email' => 'pemohon.uji@kampus.ac.id',
        'phone' => '081234567891',
        'institution_name' => 'Institut Uji Coba',
        'identification_number' => '3201010101010099',
    ]);
});

function createSekpriCandidate(
    Team $team,
    Service $service,
    string $name,
    string $email,
    bool $isLeader = false,
    bool $isActive = true,
    bool $membershipActive = true,
    ?DateTimeInterface $joinedAt = null,
    string $role = RoleName::LEADERSHIP_SECRETARY->value,
): array {
    $user = User::factory()->create([
        'name' => $name,
        'email' => $email,
        'email_verified_at' => now(),
    ])->assignRole($role);

    $staff = Staff::factory()->create([
        'user_id' => $user->id,
        'name' => $name,
        'email' => $email,
        'is_active' => $isActive,
    ]);

    $team->staff()->attach($staff->id, [
        'id' => (string) Str::uuid(),
        'is_active' => $membershipActive,
        'is_leader' => $isLeader,
        'joined_at' => $joinedAt ?? now(),
    ]);

    $staff->services()->syncWithoutDetaching([$service->id]);

    return compact('user', 'staff');
}

function upcomingScheduleString(int $daysAhead = 4, int $hour = 10): string
{
    $dt = Carbon::now('Asia/Jakarta')->addDays($daysAhead)->setTime($hour, 0);
    while ($dt->isWeekend()) {
        $dt->addDay();
    }

    return $dt->format('Y-m-d\TH:i');
}

test('leadership service seeder sets SEKPRI as owner_team_id and activates team_service link', function () {
    expect($this->service->owner_team_id)->toBe($this->teamSekpri->id)
        ->and($this->teamSekpri->activeServices()->whereKey($this->service->id)->exists())->toBeTrue();
});

test('eligible SEKPRI leader is chosen as default PIC regardless of alphabetical name', function () {
    createSekpriCandidate($this->teamSekpri, $this->service, 'Andi Anggota', 'andi@ditdaya.test', isLeader: false, joinedAt: now()->subDays(10));
    $leader = createSekpriCandidate($this->teamSekpri, $this->service, 'Zainab Ketua', 'zainab@ditdaya.test', isLeader: true, joinedAt: now());

    $this->actingAs($this->visitorUser)->post(route('appointments.store'), [
        'service_id' => $this->service->id,
        'scheduled_at' => upcomingScheduleString(),
        'purpose' => 'Audiensi dengan pimpinan.',
        'letter' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ])->assertRedirect(route('appointments.index'));

    $appointment = Appointment::sole();
    expect($appointment->staff_id)->toBe($leader['staff']->id)
        ->and($appointment->team_id)->toBe($this->teamSekpri->id);
});

test('when SEKPRI leader is ineligible fallback chooses deterministically by tenure not alphabetical order', function () {
    // Leader lacks SEKPRI role -> ineligible
    createSekpriCandidate(
        $this->teamSekpri,
        $this->service,
        'Aulia Leader Biasa',
        'aulia@ditdaya.test',
        isLeader: true,
        joinedAt: now()->subDays(20),
        role: RoleName::STAFF->value,
    );

    // Two eligible members: Zulfa joined earlier than Budi, yet Budi is alphabetically first
    $zulfa = createSekpriCandidate($this->teamSekpri, $this->service, 'Zulfa Senior', 'zulfa@ditdaya.test', isLeader: false, joinedAt: now()->subDays(10));
    createSekpriCandidate($this->teamSekpri, $this->service, 'Budi Baru', 'budi@ditdaya.test', isLeader: false, joinedAt: now()->subDay());

    $this->actingAs($this->visitorUser)->post(route('appointments.store'), [
        'service_id' => $this->service->id,
        'scheduled_at' => upcomingScheduleString(),
        'purpose' => 'Uji urutan deterministik fallback.',
        'letter' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ])->assertRedirect(route('appointments.index'));

    $appointment = Appointment::sole();
    expect($appointment->staff_id)->toBe($zulfa['staff']->id)
        ->and($appointment->team_id)->toBe($this->teamSekpri->id);
});

test('even if owner_team_id were null defaultCandidate still resolves SEKPRI leader cleanly', function () {
    $this->service->forceFill(['owner_team_id' => null])->save();
    createSekpriCandidate($this->teamSekpri, $this->service, 'Andi Anggota', 'andi@ditdaya.test', isLeader: false, joinedAt: now()->subDays(5));
    $leader = createSekpriCandidate($this->teamSekpri, $this->service, 'Zahara Leader', 'zahara@ditdaya.test', isLeader: true, joinedAt: now());

    $validation = app(AssignmentValidationService::class);
    $candidates = $validation->candidates($this->service);
    expect($validation->defaultCandidate($this->service, $candidates)?->id)->toBe($leader['staff']->id);
});

test('appointment creation fails cleanly with no orphan record when no SEKPRI candidate is eligible', function () {
    // Only an inactive SEKPRI staff & a STAFF role member exist
    createSekpriCandidate($this->teamSekpri, $this->service, 'Nonaktif Sekpri', 'off@ditdaya.test', isLeader: true, isActive: false);
    createSekpriCandidate($this->teamSekpri, $this->service, 'Bukan Sekpri', 'nonrole@ditdaya.test', isLeader: false, role: RoleName::STAFF->value);

    $response = $this->actingAs($this->visitorUser)->post(route('appointments.store'), [
        'service_id' => $this->service->id,
        'scheduled_at' => upcomingScheduleString(),
        'purpose' => 'Gagal tanpa PIC eligible.',
        'letter' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error');
    expect(Appointment::count())->toBe(0);
});

test('reassignment rejects missing reason, rejects ineligible candidates, succeeds with eligible SEKPRI staff_id and reason, and keeps calendar and emails clean', function () {
    $leader = createSekpriCandidate($this->teamSekpri, $this->service, 'Anis Apriliawati', 'anis@ditdaya.test', isLeader: true, joinedAt: now()->subDays(5));
    $eligibleAlt = createSekpriCandidate($this->teamSekpri, $this->service, 'Farhan Sekpri', 'farhan.sekpri@ditdaya.test', isLeader: false, joinedAt: now());
    $inactiveAlt = createSekpriCandidate($this->teamSekpri, $this->service, 'Nonaktif Sekpri', 'nonaktif@ditdaya.test', isLeader: false, isActive: false);

    // User holding SEKPRI role without Staff profile
    $unlinkedUser = User::factory()->create([
        'name' => 'Sekpri Tanpa Staff',
        'email' => 'tanpastaff@ditdaya.test',
    ])->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    // Member holding 2 active teams -> ineligible
    $otherTeam = Team::factory()->create(['code' => 'UMUM', 'name' => 'Tim Umum', 'is_active' => true]);
    $multiTeam = createSekpriCandidate($this->teamSekpri, $this->service, 'Sekpri Multi Tim', 'multi@ditdaya.test', isLeader: false);
    $otherTeam->staff()->attach($multiTeam['staff']->id, [
        'id' => (string) Str::uuid(),
        'is_active' => true,
        'joined_at' => now(),
    ]);

    $this->actingAs($this->visitorUser)->post(route('appointments.store'), [
        'service_id' => $this->service->id,
        'scheduled_at' => upcomingScheduleString(),
        'purpose' => 'Uji perubahan PIC oleh Admin.',
        'letter' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ])->assertRedirect();

    $appointment = Appointment::sole();
    $correspondence = $appointment->leadershipCorrespondence;
    $eventId = GoogleCalendarEventId::generate($appointment->id);

    // Process initial calendar event on Pending -> includes Visitor + initial Leader PIC (Anis)
    $gateway = Mockery::mock(GoogleCalendarGateway::class);
    $gateway->shouldReceive('getEvent')->with($eventId)->once()
        ->andReturn(GoogleCalendarGatewayResult::notFound('not_found', 'Not found'));
    $gateway->shouldReceive('createEvent')
        ->with($eventId, Mockery::on(function ($payload) use ($leader): bool {
            $emails = collect($payload['attendees'])->pluck('email')->all();

            return $emails === [$this->visitor->email, $leader['user']->email];
        }))
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'status' => 'confirmed']));
    $worker = new GoogleCalendarOutboxWorker($gateway);
    expect($worker->process($worker->claimNextEligible()))->toBeTrue();

    // 1. assignment-options returns ONLY eligible SEKPRI staff in dropdown, plus clear diagnostics for ineligible accounts
    $options = $this->actingAs($this->admin)
        ->getJson(route('appointments.assignment-options', $appointment))
        ->assertOk()
        ->json();

    expect(collect($options['candidates'])->pluck('id')->all())
        ->toEqualCanonicalizing([$leader['staff']->id, $eligibleAlt['staff']->id])
        ->and($options['ineligible_candidates'])->not->toBeEmpty()
        ->and(collect($options['ineligible_candidates'])->pluck('email')->all())
        ->toContain('nonaktif@ditdaya.test', 'tanpastaff@ditdaya.test', 'multi@ditdaya.test');

    // 2. Reassignment WITHOUT reason is rejected
    $this->actingAs($this->admin)
        ->put(route('appointments.assignment.update', $appointment), [
            'team_id' => $this->teamSekpri->id,
            'staff_id' => $eligibleAlt['staff']->id,
            'reason' => '',
        ])
        ->assertSessionHasErrors('reason');
    expect($appointment->fresh()->staff_id)->toBe($leader['staff']->id);

    // 3. Reassignment to INELIGIBLE staff fails validation
    $this->actingAs($this->admin)
        ->put(route('appointments.assignment.update', $appointment), [
            'team_id' => $this->teamSekpri->id,
            'staff_id' => $inactiveAlt['staff']->id,
            'reason' => 'Coba staff nonaktif',
        ])
        ->assertSessionHasErrors('staff_id');

    $this->actingAs($this->admin)
        ->put(route('appointments.assignment.update', $appointment), [
            'team_id' => $this->teamSekpri->id,
            'staff_id' => $multiTeam['staff']->id,
            'reason' => 'Coba staff multi-tim',
        ])
        ->assertSessionHasErrors('staff_id');

    // Clear mail recorded during creation
    Mail::fake();

    // 4. Valid reassignment WITH eligible SEKPRI staff.id + reason succeeds
    $this->actingAs($this->admin)
        ->put(route('appointments.assignment.update', $appointment), [
            'team_id' => $this->teamSekpri->id,
            'staff_id' => $eligibleAlt['staff']->id,
            'reason' => 'Dialihkan ke petugas SEKPRI pengganti.',
        ])
        ->assertRedirect();

    $appointment->refresh();
    expect($appointment->staff_id)->toBe($eligibleAlt['staff']->id)
        ->and($appointment->team_id)->toBe($this->teamSekpri->id)
        ->and($appointment->assigned_by)->toBe($this->admin->id)
        ->and($appointment->status)->toBe('Pending')
        ->and($appointment->assignmentHistories()->count())->toBe(2);

    // Notifications: PIC baru receives meeting.assigned (1 email -> leadership-correspondences.show); PIC lama receives meeting.unassigned
    $newNotif = DatabaseNotification::where('notifiable_id', $eligibleAlt['user']->id)
        ->where('type', 'meeting.assigned')
        ->sole();
    expect($newNotif->data['url'])->toBe(route('leadership-correspondences.show', $correspondence));

    Mail::assertSent(NotificationMail::class, 2);
    Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail): bool => $mail->hasTo($eligibleAlt['user']->email)
        && $mail->url === route('leadership-correspondences.show', $correspondence));
    Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail): bool => $mail->hasTo($leader['user']->email));
    Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $mail): bool => $mail->hasTo($this->visitor->email));

    // Google Calendar updates SAME event ID without duplicate mapping
    $latestOutbox = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)
        ->where('operation', GoogleCalendarOutboxOperation::Upsert)
        ->latest('id')
        ->first();
    expect($latestOutbox)->not->toBeNull();

    $gateway->shouldReceive('getEvent')->with($eventId)->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'etag' => '"v1"', 'status' => 'confirmed']));
    $gateway->shouldReceive('patchEvent')
        ->with($eventId, Mockery::on(function ($payload) use ($eligibleAlt, $leader): bool {
            $emails = collect($payload['attendees'])->pluck('email')->all();

            return in_array($this->visitor->email, $emails, true)
                && in_array($eligibleAlt['user']->email, $emails, true)
                && ! in_array($leader['user']->email, $emails, true);
        }), '"v1"')
        ->once()
        ->andReturn(GoogleCalendarGatewayResult::success(['id' => $eventId, 'status' => 'confirmed']));
    expect($worker->process($worker->claimNextEligible()))->toBeTrue();

    expect(AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->count())->toBe(1)
        ->and(AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->sole()->google_event_id)->toBe($eventId)
        ->and(AppointmentGoogleCalendarMapping::where('appointment_id', $appointment->id)->sole()->sync_status)->toBe(GoogleCalendarSyncStatus::Synced);

    // 5. Idempotency check: Verification (Pending -> Approved) does not queue new upsert or re-send calendar invite
    $outboxCountBeforeVerify = GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->count();
    $this->actingAs($eligibleAlt['user'])->post(route('appointments.approve', $appointment))->assertRedirect();
    expect(GoogleCalendarOutboxItem::where('appointment_id', $appointment->id)->count())->toBe($outboxCountBeforeVerify)
        ->and($worker->claimNextEligible())->toBeNull();
});
