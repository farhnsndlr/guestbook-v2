<?php

use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AssignmentLetterService;
use App\Services\RbacService;
use App\Services\TeamManagementService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('assignment-letters');
    app(RbacService::class)->syncRolesAndPermissions();

    $this->adminUser = User::factory()->create(['email' => 'admin.notif@ditdaya.test']);
    $this->adminUser->assignRole(RoleName::ADMINISTRATOR->value);

    $this->frontOfficeUser = User::factory()->create(['email' => 'fo.notif@ditdaya.test']);
    $this->frontOfficeUser->assignRole(RoleName::FRONT_OFFICE->value);

    $this->service = Service::factory()->create(['is_active' => true, 'name' => 'Layanan Pendanaan Sarpras']);
    $this->team = presentServiceTeam($this->service);
    $this->staff = newApptNotifStaff($this->team, $this->service);
    $this->visitor = Visitor::factory()->create(['name' => 'Siti Aminah']);
});

function newApptNotifStaff($team, Service $service): Staff
{
    $staff = Staff::factory()->create(['is_active' => true]);
    app(TeamManagementService::class)->addMember($team, $staff);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create([
        'staff_id' => $staff->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => StaffAttendanceStatus::Present,
    ]);

    return $staff;
}

function newApptNotifLetter(): UploadedFile
{
    return UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf');
}

function newApptNotifFutureDate(): string
{
    return now()->next(Carbon::TUESDAY)->setTime(10, 0)->format('Y-m-d\TH:i');
}

function newApptNotifPayload(Visitor $visitor, Service $service, Staff $staff, string $scheduledAt): array
{
    return [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => $scheduledAt,
        'purpose' => 'Konsultasi program',
        'letter' => newApptNotifLetter(),
    ];
}

function newApptNotifClear(): void
{
    DatabaseNotification::query()->delete();
    Mail::fake();
}

test('1. a new appointment notifies administrators in-app', function () {
    $this->actingAs($this->frontOfficeUser)
        ->post(route('appointments.store'), newApptNotifPayload($this->visitor, $this->service, $this->staff, newApptNotifFutureDate()))
        ->assertRedirect(route('appointments.index'));

    $notification = DatabaseNotification::where('notifiable_id', $this->adminUser->id)->first();

    expect($notification)->not->toBeNull()
        ->and($notification->type)->toBe('appointment.created')
        ->and($notification->data['title'])->toBe('Janji Temu Baru')
        ->and($notification->data['message'])->toContain('Siti Aminah')
        ->and($notification->data['message'])->toContain('Layanan Pendanaan Sarpras')
        ->and($notification->data['url'])->toBe(route('appointments.show', Appointment::sole()));
});

test('2. a new appointment notifies front office in-app', function () {
    $this->actingAs($this->adminUser)
        ->post(route('appointments.store'), newApptNotifPayload($this->visitor, $this->service, $this->staff, newApptNotifFutureDate()))
        ->assertRedirect(route('appointments.index'));

    $notification = DatabaseNotification::where('notifiable_id', $this->frontOfficeUser->id)->first();

    expect($notification)->not->toBeNull()
        ->and($notification->type)->toBe('appointment.created')
        ->and($notification->data['title'])->toBe('Janji Temu Baru');
});

test('3. the appointment email is sent to valid recipients of both roles with the service subject', function () {
    $this->actingAs($this->frontOfficeUser)
        ->post(route('appointments.store'), newApptNotifPayload($this->visitor, $this->service, $this->staff, newApptNotifFutureDate()))
        ->assertRedirect();

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail): bool {
        if (! $mail->hasTo($this->adminUser->email)) {
            return false;
        }

        expect($mail->subject)->toBe('Janji Temu Baru — Layanan Pendanaan Sarpras');

        return true;
    });

    Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail): bool => $mail->hasTo($this->frontOfficeUser->email));
});

test('4. an appointment months away still notifies immediately on creation', function () {
    $farFuture = now()->addMonths(3)->next(Carbon::MONDAY)->setTime(10, 0)->format('Y-m-d\TH:i');

    $response = $this->actingAs($this->frontOfficeUser)
        ->post(route('appointments.store'), newApptNotifPayload($this->visitor, $this->service, $this->staff, $farFuture))
        ->assertRedirect();

    $appointment = Appointment::sole();

    expect($appointment->scheduled_at->gt(now()->addMonth()))->toBeTrue()
        ->and(DatabaseNotification::where('notifiable_id', $this->adminUser->id)->count())->toBe(1)
        ->and(DatabaseNotification::where('notifiable_id', $this->frontOfficeUser->id)->count())->toBe(1);
});

test('5. a walk-in visit does not trigger a new-appointment notification', function () {
    $this->actingAs($this->frontOfficeUser)->post(route('visits.store'), [
        'visitor_id' => $this->visitor->id,
        'staff_id' => $this->staff->id,
        'service_id' => $this->service->id,
        'visit_source' => 'Walk-in',
        'letter' => newApptNotifLetter(),
    ])->assertRedirect();

    expect(Appointment::count())->toBe(0)
        ->and(DatabaseNotification::where('type', 'appointment.created')->count())->toBe(0);
});

test('6. a rolled-back appointment creation does not notify', function () {
    $this->mock(AssignmentLetterService::class, function ($mock): void {
        $mock->shouldReceive('upload')->andThrow(new RuntimeException('Simulated storage failure.'));
    });

    $this->actingAs($this->frontOfficeUser)
        ->post(route('appointments.store'), newApptNotifPayload($this->visitor, $this->service, $this->staff, newApptNotifFutureDate()))
        ->assertStatus(500);

    expect(Appointment::count())->toBe(0)
        ->and(DatabaseNotification::where('type', 'appointment.created')->count())->toBe(0);
    Mail::assertNotSent(NotificationMail::class);
});

test('7. editing an existing appointment does not send a new notification', function () {
    $this->actingAs($this->frontOfficeUser)
        ->post(route('appointments.store'), newApptNotifPayload($this->visitor, $this->service, $this->staff, newApptNotifFutureDate()))
        ->assertRedirect();

    newApptNotifClear();
    $appointment = Appointment::sole();

    $this->actingAs($this->adminUser)
        ->put(route('appointments.update', $appointment), ['purpose' => 'Tujuan diperbarui'])
        ->assertRedirect();

    expect(DatabaseNotification::where('type', 'appointment.created')->count())->toBe(0);
    Mail::assertNotSent(NotificationMail::class);
});

test('8. reassigning the PIC does not trigger a new-appointment notification', function () {
    $this->actingAs($this->frontOfficeUser)
        ->post(route('appointments.store'), newApptNotifPayload($this->visitor, $this->service, $this->staff, newApptNotifFutureDate()))
        ->assertRedirect();

    newApptNotifClear();

    $otherStaff = newApptNotifStaff($this->team, $this->service);

    $this->actingAs($this->adminUser)
        ->put(route('appointments.assignment.update', Appointment::sole()), [
            'staff_id' => $otherStaff->id,
            'reason' => 'Alih tanggung jawab',
        ])
        ->assertRedirect();

    expect(DatabaseNotification::where('type', 'appointment.created')->count())->toBe(0);
});

test('9. a single creation produces exactly one notification and one email per recipient', function () {
    $this->actingAs($this->frontOfficeUser)
        ->post(route('appointments.store'), newApptNotifPayload($this->visitor, $this->service, $this->staff, newApptNotifFutureDate()))
        ->assertRedirect();

    expect(DatabaseNotification::where('notifiable_id', $this->adminUser->id)->where('type', 'appointment.created')->count())->toBe(1)
        ->and(DatabaseNotification::where('notifiable_id', $this->frontOfficeUser->id)->where('type', 'appointment.created')->count())->toBe(1);

    expect(Mail::sent(NotificationMail::class)->filter(fn (NotificationMail $mail): bool => $mail->hasTo($this->adminUser->email)))->toHaveCount(1)
        ->and(Mail::sent(NotificationMail::class)->filter(fn (NotificationMail $mail): bool => $mail->hasTo($this->frontOfficeUser->email)))->toHaveCount(1);
});

test('10. the notification email reuses the shared template and Asia/Jakarta schedule', function () {
    $scheduledAt = now()->next(Carbon::TUESDAY)->setTime(10, 0);

    $this->actingAs($this->frontOfficeUser)
        ->post(route('appointments.store'), newApptNotifPayload($this->visitor, $this->service, $this->staff, $scheduledAt->format('Y-m-d\TH:i')))
        ->assertRedirect();

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($scheduledAt): bool {
        if (! $mail->hasTo($this->adminUser->email)) {
            return false;
        }

        $html = $mail->render();

        expect($mail->title)->toBe('Janji Temu Baru — Layanan Pendanaan Sarpras');
        expect($html)->toContain('Siti Aminah')
            ->toContain('Layanan Pendanaan Sarpras')
            ->toContain($scheduledAt->translatedFormat('d F Y'))
            ->toContain('Waktu Pendaftaran');

        return true;
    });
});
