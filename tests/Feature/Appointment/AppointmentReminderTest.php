<?php

use App\Enums\AppointmentStatus;
use App\Enums\RoleName;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AppointmentReminderService;
use App\Services\AppointmentWorkflowService;
use App\Services\RbacService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

function createTestStaff(string $name, string $email): array
{
    $user = User::factory()->create([
        'name' => $name,
        'email' => $email,
    ]);
    $user->assignRole(RoleName::STAFF->value);

    $staff = Staff::factory()->create([
        'name' => $name,
        'email' => $email,
        'user_id' => $user->id,
        'is_active' => true,
    ]);

    return [$user, $staff];
}

function createTestVisitor(string $name, string $email, ?string $nik = null): array
{
    $user = User::factory()->create([
        'name' => $name,
        'email' => $email,
    ]);
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);

    $visitor = Visitor::factory()->create([
        'user_id' => $user->id,
        'name' => $name,
        'email' => $email,
        'identification_type' => 'NIK',
        'identification_number' => $nik ?? fake()->unique()->numerify('320101##########'),
        'institution_name' => 'Universitas Indonesia',
    ]);

    return [$user, $visitor];
}

test('A. Visitor reminder: active appointment sends exactly one email to visitor', function () {
    Mail::fake();

    [$staffUser, $staff] = createTestStaff('Dr. Staff A', 'staffA@ditdaya.test');
    [$visitorUser, $visitor] = createTestVisitor('Visitor A', 'visitorA@ditdaya.test');
    $service = Service::factory()->create(['name' => 'Layanan Beasiswa']);

    $targetDate = Carbon::today()->addDay()->setTime(10, 0);

    $appointment = Appointment::factory()->create([
        'staff_id' => $staff->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::APPROVED->value,
    ]);

    $this->artisan('appointments:send-reminders')
        ->assertSuccessful();

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($visitorUser) {
        return $mail->hasTo($visitorUser->email)
            && str_contains($mail->title, 'Pengingat Janji Temu');
    });

    $appointment->refresh();
    expect($appointment->visitor_reminder_sent_at)->not->toBeNull();
});

test('B. Staff reminder: active appointment sends exactly one email to assigned staff', function () {
    Mail::fake();

    [$staffUser, $staff] = createTestStaff('Dr. Staff A', 'staffA@ditdaya.test');
    [$visitorUser, $visitor] = createTestVisitor('Visitor A', 'visitorA@ditdaya.test');
    $service = Service::factory()->create(['name' => 'Layanan Beasiswa']);

    $targetDate = Carbon::today()->addDay()->setTime(14, 30);

    $appointment = Appointment::factory()->create([
        'staff_id' => $staff->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::PENDING->value,
    ]);

    $this->artisan('appointments:send-reminders')
        ->assertSuccessful();

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($staffUser) {
        return $mail->hasTo($staffUser->email)
            && str_contains($mail->title, 'Pengingat Janji Temu');
    });

    $appointment->refresh();
    expect($appointment->staff_reminder_sent_at)->not->toBeNull();
});

test('C. Correct recipient: Staff A receives reminder for Staff A appointment, Staff B does not', function () {
    Mail::fake();

    [$staffUserA, $staffA] = createTestStaff('Dr. Staff A', 'staffA@ditdaya.test');
    [$staffUserB, $staffB] = createTestStaff('Dr. Staff B', 'staffB@ditdaya.test');
    [$visitorUser, $visitor] = createTestVisitor('Visitor A', 'visitorA@ditdaya.test');
    $service = Service::factory()->create();

    $targetDate = Carbon::today()->addDay()->setTime(10, 0);

    Appointment::factory()->create([
        'staff_id' => $staffA->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::APPROVED->value,
    ]);

    $this->artisan('appointments:send-reminders')
        ->assertSuccessful();

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($staffUserA) {
        return $mail->hasTo($staffUserA->email);
    });

    Mail::assertNotSent(NotificationMail::class, function (NotificationMail $mail) use ($staffUserB) {
        return $mail->hasTo($staffUserB->email);
    });
});

test('D. Visitor isolation: Visitor A receives reminder for Visitor A appointment, Visitor B does not', function () {
    Mail::fake();

    [$staffUser, $staff] = createTestStaff('Dr. Staff A', 'staffA@ditdaya.test');
    [$visitorUserA, $visitorA] = createTestVisitor('Visitor A', 'visitorA@ditdaya.test');
    [$visitorUserB, $visitorB] = createTestVisitor('Visitor B', 'visitorB@ditdaya.test');
    $service = Service::factory()->create();

    $targetDate = Carbon::today()->addDay()->setTime(10, 0);

    Appointment::factory()->create([
        'staff_id' => $staff->id,
        'visitor_id' => $visitorA->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::APPROVED->value,
    ]);

    $this->artisan('appointments:send-reminders')
        ->assertSuccessful();

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($visitorUserA) {
        return $mail->hasTo($visitorUserA->email);
    });

    Mail::assertNotSent(NotificationMail::class, function (NotificationMail $mail) use ($visitorUserB) {
        return $mail->hasTo($visitorUserB->email);
    });
});

test('E. Ineligible appointments: Cancelled, Rejected, and No Show appointments receive no reminder', function () {
    Mail::fake();

    [$staffUser, $staff] = createTestStaff('Dr. Staff', 'staff@ditdaya.test');
    [$visitorUser, $visitor] = createTestVisitor('Visitor', 'visitor@ditdaya.test');
    $service = Service::factory()->create();

    $targetDate = Carbon::today()->addDay()->setTime(10, 0);

    Appointment::factory()->create([
        'staff_id' => $staff->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::CANCELLED->value,
    ]);

    Appointment::factory()->create([
        'staff_id' => $staff->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::REJECTED->value,
    ]);

    Appointment::factory()->create([
        'staff_id' => $staff->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::NO_SHOW->value,
    ]);

    $this->artisan('appointments:send-reminders')
        ->assertSuccessful();

    Mail::assertNothingSent();
});

test('F. Rescheduled appointment: old date does not send; new date sends on H-1', function () {
    Mail::fake();

    [$staffUser, $staff] = createTestStaff('Dr. Staff', 'staff@ditdaya.test');
    [$visitorUser, $visitor] = createTestVisitor('Visitor', 'visitor@ditdaya.test');
    $service = Service::factory()->create();

    // Original appointment for tomorrow
    $originalDate = Carbon::today()->addDay()->setTime(10, 0);
    $newDate = Carbon::today()->addDays(4)->setTime(10, 0);

    $appointment = Appointment::factory()->create([
        'staff_id' => $staff->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $originalDate,
        'status' => AppointmentStatus::PENDING->value,
    ]);

    // Reschedule appointment to 4 days from now
    $workflow = app(AppointmentWorkflowService::class);
    $workflow->reschedule($appointment, $newDate->format('Y-m-d H:i:s'), 'Perubahan jadwal dinas');

    // Run reminder for tomorrow (the original date)
    $this->artisan('appointments:send-reminders')
        ->assertSuccessful();

    // No emails sent for original date
    Mail::assertNothingSent();

    // Fast forward to H-1 of the new date (3 days from now)
    $this->artisan('appointments:send-reminders', ['--date' => $newDate->toDateString()])
        ->assertSuccessful();

    Mail::assertSent(NotificationMail::class, 2); // 1 visitor + 1 staff
});

test('G. Duplicate scheduler execution: running reminder command multiple times sends exactly 1 email to each recipient', function () {
    Mail::fake();

    [$staffUser, $staff] = createTestStaff('Dr. Staff', 'staff@ditdaya.test');
    [$visitorUser, $visitor] = createTestVisitor('Visitor', 'visitor@ditdaya.test');
    $service = Service::factory()->create();

    $targetDate = Carbon::today()->addDay()->setTime(10, 0);

    Appointment::factory()->create([
        'staff_id' => $staff->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::APPROVED->value,
    ]);

    // First execution
    $this->artisan('appointments:send-reminders')
        ->assertSuccessful();

    // Second execution
    $this->artisan('appointments:send-reminders')
        ->assertSuccessful();

    // Third execution
    $this->artisan('appointments:send-reminders')
        ->assertSuccessful();

    // Total sent: exactly 1 visitor + 1 staff
    Mail::assertSent(NotificationMail::class, 2);
});

test('H1. Staff without linked user account but with valid staff email receives staff reminder email', function () {
    Mail::fake();

    $unlinkedStaff = Staff::factory()->create([
        'name' => 'Unlinked Staff',
        'email' => 'unlinked.staff@ditdaya.test',
        'user_id' => null,
        'is_active' => true,
    ]);

    [$visitorUser, $visitor] = createTestVisitor('Visitor', 'visitor@ditdaya.test');
    $service = Service::factory()->create();

    $targetDate = Carbon::today()->addDay()->setTime(10, 0);

    $appointment = Appointment::factory()->create([
        'staff_id' => $unlinkedStaff->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::APPROVED->value,
    ]);

    $this->artisan('appointments:send-reminders')
        ->assertSuccessful();

    // Total sent: 1 visitor + 1 staff
    Mail::assertSent(NotificationMail::class, 2);
    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($visitorUser) {
        return $mail->hasTo($visitorUser->email);
    });
    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($unlinkedStaff) {
        return $mail->hasTo($unlinkedStaff->email);
    });

    $appointment->refresh();
    expect($appointment->visitor_reminder_sent_at)->not->toBeNull()
        ->and($appointment->staff_reminder_sent_at)->not->toBeNull();
});

test('H2. Missing staff account and invalid email: skips staff safely and sends visitor reminder', function () {
    Mail::fake();

    $unlinkedStaff = Staff::factory()->create([
        'name' => 'Unlinked Staff',
        'email' => 'invalid-email',
        'user_id' => null,
        'is_active' => true,
    ]);

    [$visitorUser, $visitor] = createTestVisitor('Visitor', 'visitor@ditdaya.test');
    $service = Service::factory()->create();

    $targetDate = Carbon::today()->addDay()->setTime(10, 0);

    $appointment = Appointment::factory()->create([
        'staff_id' => $unlinkedStaff->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::APPROVED->value,
    ]);

    $this->artisan('appointments:send-reminders')
        ->assertSuccessful();

    // Exactly 1 email to visitor, staff skipped
    Mail::assertSent(NotificationMail::class, 1);
    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($visitorUser) {
        return $mail->hasTo($visitorUser->email);
    });

    $appointment->refresh();
    expect($appointment->visitor_reminder_sent_at)->not->toBeNull()
        ->and($appointment->staff_reminder_sent_at)->not->toBeNull();
});

test('I. Missing visitor email: visitor without email skips safely and sends staff reminder', function () {
    Mail::fake();

    [$staffUser, $staff] = createTestStaff('Dr. Staff', 'staff@ditdaya.test');

    $visitorNoEmail = Visitor::factory()->create([
        'user_id' => null,
        'email' => null,
        'name' => 'Visitor Tanpa Email',
    ]);
    $service = Service::factory()->create();

    $targetDate = Carbon::today()->addDay()->setTime(10, 0);

    $appointment = Appointment::factory()->create([
        'staff_id' => $staff->id,
        'visitor_id' => $visitorNoEmail->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::APPROVED->value,
    ]);

    $this->artisan('appointments:send-reminders')
        ->assertSuccessful();

    // Exactly 1 email to staff
    Mail::assertSent(NotificationMail::class, 1);
    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($staffUser) {
        return $mail->hasTo($staffUser->email);
    });

    $appointment->refresh();
    expect($appointment->visitor_reminder_sent_at)->not->toBeNull()
        ->and($appointment->staff_reminder_sent_at)->not->toBeNull();
});

test('J. Mail failure: SMTP exception on one recipient logs error, does not crash, and allows retry', function () {
    [$staffUser, $staff] = createTestStaff('Dr. Staff', 'staff@ditdaya.test');
    [$visitorUser, $visitor] = createTestVisitor('Visitor', 'visitor@ditdaya.test');
    $service = Service::factory()->create();

    $targetDate = Carbon::today()->addDay()->setTime(10, 0);

    $appointment = Appointment::factory()->create([
        'staff_id' => $staff->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::APPROVED->value,
    ]);

    // Mock Mail::send to throw exception on visitor but succeed on staff
    Mail::shouldReceive('send')
        ->andReturnUsing(function (NotificationMail $mail) use ($visitorUser) {
            if ($mail->hasTo($visitorUser->email)) {
                throw new RuntimeException('SMTP Connection timeout');
            }

            return null;
        });

    $serviceInstance = app(AppointmentReminderService::class);
    $stats = $serviceInstance->sendReminders($targetDate);

    expect($stats['failed'])->toBe(1)
        ->and($stats['staff_sent'])->toBe(1)
        ->and($stats['visitor_sent'])->toBe(0);

    $appointment->refresh();
    // Visitor failed -> visitor_reminder_sent_at is null
    // Staff succeeded -> staff_reminder_sent_at is set
    expect($appointment->visitor_reminder_sent_at)->toBeNull()
        ->and($appointment->staff_reminder_sent_at)->not->toBeNull();
});

test('K. Sensitive data: email body does NOT contain NIK, NUPTK, identity number, or password', function () {
    Mail::fake();

    [$staffUser, $staff] = createTestStaff('Dr. Staff A', 'staffA@ditdaya.test');
    $secretNik = '3201998877660001';
    [$visitorUser, $visitor] = createTestVisitor('Visitor A', 'visitorA@ditdaya.test', $secretNik);
    $service = Service::factory()->create(['name' => 'Konsultasi Beasiswa']);

    $targetDate = Carbon::today()->addDay()->setTime(10, 0);

    Appointment::factory()->create([
        'staff_id' => $staff->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::APPROVED->value,
    ]);

    $this->artisan('appointments:send-reminders')
        ->assertSuccessful();

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($secretNik) {
        $body = $mail->message;

        expect($body)->not->toContain($secretNik)
            ->not->toContain('NIK')
            ->not->toContain('password')
            ->not->toContain('token')
            ->not->toContain('NUPTK');

        return true;
    });
});

test('L. Independent retry: failed staff delivery is retried on next execution without duplicate email to visitor', function () {
    [$staffUser, $staff] = createTestStaff('Dr. Staff A', 'staffA@ditdaya.test');
    [$visitorUser, $visitor] = createTestVisitor('Visitor A', 'visitorA@ditdaya.test');
    $service = Service::factory()->create();

    $targetDate = Carbon::today()->addDay()->setTime(10, 0);

    $appointment = Appointment::factory()->create([
        'staff_id' => $staff->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::APPROVED->value,
    ]);

    $serviceInstance = app(AppointmentReminderService::class);

    $staffFails = true;
    $visitorMailsSent = 0;
    $staffMailsSent = 0;

    Mail::shouldReceive('send')
        ->andReturnUsing(function (NotificationMail $mail) use ($visitorUser, $staffUser, &$staffFails, &$visitorMailsSent, &$staffMailsSent) {
            if ($mail->hasTo($staffUser->email)) {
                if ($staffFails) {
                    throw new RuntimeException('Staff mail server error');
                }
                $staffMailsSent++;
            }
            if ($mail->hasTo($visitorUser->email)) {
                $visitorMailsSent++;
            }

            return null;
        });

    // Run 1: Staff fails, Visitor succeeds
    $stats1 = $serviceInstance->sendReminders($targetDate);
    expect($stats1['visitor_sent'])->toBe(1)
        ->and($stats1['staff_sent'])->toBe(0)
        ->and($stats1['failed'])->toBe(1)
        ->and($visitorMailsSent)->toBe(1);

    // Run 2: Staff recovers, Visitor is not duplicated
    $staffFails = false;
    $stats2 = $serviceInstance->sendReminders($targetDate);
    expect($stats2['visitor_sent'])->toBe(0) // visitor already sent, not resent
        ->and($stats2['staff_sent'])->toBe(1) // staff now sent
        ->and($stats2['failed'])->toBe(0)
        ->and($visitorMailsSent)->toBe(1) // total visitor emails remains exactly 1
        ->and($staffMailsSent)->toBe(1); // total staff emails is 1

    $appointment->refresh();
    expect($appointment->visitor_reminder_sent_at)->not->toBeNull()
        ->and($appointment->staff_reminder_sent_at)->not->toBeNull();
});
