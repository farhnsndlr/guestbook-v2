<?php

use App\Actions\Fortify\ResetUserPassword;
use App\Enums\AppointmentStatus;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\PasswordChangedNotification;
use App\Services\AppointmentReminderService;
use App\Services\NotificationService;
use App\Services\RbacService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('1. Email verification mail renders official Ditdaya branding, 60-min expiry, and security notice', function () {
    $user = User::factory()->unverified()->create([
        'name' => 'Budi Pratama',
        'email' => 'budi@example.test',
    ]);

    $notification = new VerifyEmail;
    $mailMessage = $notification->toMail($user);

    expect($mailMessage->subject)->toBe('Verifikasi Alamat Email Anda — Portal Layanan Ditdaya');

    $html = (string) $mailMessage->render();

    expect($html)->toContain('Kementerian Pendidikan Tinggi, Sains, dan Teknologi')
        ->toContain('Portal Layanan Ditdaya')
        ->toContain('Direktorat Sumber Daya')
        ->toContain('Budi Pratama')
        ->toContain('Verifikasi Email')
        ->toContain('60 menit')
        ->toContain('Jika Anda tidak merasa mendaftar atau membuat akun di Portal Layanan Ditdaya');
});

test('2. Password reset mail renders official Ditdaya branding, 60-min expiry, and safe ignore warning', function () {
    $user = User::factory()->create([
        'name' => 'Siti Rahma',
        'email' => 'siti@example.test',
    ]);

    $notification = new ResetPassword('sample-test-token-12345');
    $mailMessage = $notification->toMail($user);

    expect($mailMessage->subject)->toBe('Permintaan Atur Ulang Password — Portal Layanan Ditdaya');

    $html = (string) $mailMessage->render();

    expect($html)->toContain('Kementerian Pendidikan Tinggi, Sains, dan Teknologi')
        ->toContain('Portal Layanan Ditdaya')
        ->toContain('Siti Rahma')
        ->toContain('Atur Ulang Password')
        ->toContain('60 menit')
        ->toContain('Jika Anda tidak melakukan permintaan ini, Anda dapat mengabaikan email ini')
        ->not->toContain('NIK')
        ->not->toContain('NUPTK');
});

test('3. Password changed confirmation mail is sent when user updates password in settings', function () {
    Notification::fake();

    $user = User::factory()->create([
        'name' => 'Ahmad Fauzi',
        'email' => 'ahmad@example.test',
        'password' => 'oldpassword123',
    ]);

    $this->actingAs($user)->put(route('user-password.update'), [
        'current_password' => 'oldpassword123',
        'password' => 'newpassword12345',
        'password_confirmation' => 'newpassword12345',
    ])->assertRedirect();

    Notification::assertSentTo($user, PasswordChangedNotification::class, function (PasswordChangedNotification $notif) use ($user) {
        $mail = $notif->toMail($user);
        $html = (string) $mail->render();

        expect($mail->subject)->toBe('Password Akun Anda Berhasil Diperbarui — Portal Layanan Ditdaya');
        expect($html)->toContain('Ahmad Fauzi')
            ->toContain('ahmad@example.test')
            ->toContain('Pemberitahuan Keamanan')
            ->toContain('Masuk ke Portal Layanan')
            ->not->toContain('oldpassword123')
            ->not->toContain('newpassword12345');

        return true;
    });
});

test('4. Password changed confirmation mail is sent when user resets password via token', function () {
    Notification::fake();

    $user = User::factory()->create([
        'name' => 'Dewi Lestari',
        'email' => 'dewi@example.test',
        'password' => 'oldpassword123',
    ]);

    $action = new ResetUserPassword;
    $action->reset($user, [
        'password' => 'brandnewpassword1234',
        'password_confirmation' => 'brandnewpassword1234',
    ]);

    Notification::assertSentTo($user, PasswordChangedNotification::class, function (PasswordChangedNotification $notif) use ($user) {
        $mail = $notif->toMail($user);
        $html = (string) $mail->render();

        expect($mail->subject)->toBe('Password Akun Anda Berhasil Diperbarui — Portal Layanan Ditdaya');
        expect($html)->toContain('Dewi Lestari')
            ->toContain('Pemberitahuan Keamanan')
            ->not->toContain('brandnewpassword1234');

        return true;
    });
});

test('5. H-1 Appointment reminder for visitor renders structured details and attendance instructions', function () {
    Mail::fake();

    $staffUser = User::factory()->create(['name' => 'Dr. Hendra Wijaya', 'email' => 'hendra@ditdaya.test']);
    $staff = Staff::factory()->create(['name' => 'Dr. Hendra Wijaya', 'email' => 'hendra@ditdaya.test', 'user_id' => $staffUser->id]);

    $visitorUser = User::factory()->create(['name' => 'Rina Gunawan', 'email' => 'rina@univ.test']);
    $visitor = Visitor::factory()->create([
        'user_id' => $visitorUser->id,
        'name' => 'Rina Gunawan',
        'email' => 'rina@univ.test',
        'institution_name' => 'Universitas Indonesia',
    ]);

    $service = Service::factory()->create(['name' => 'Konsultasi Beasiswa Dikti']);

    $targetDate = Carbon::today()->addDay()->setTime(10, 0);

    $appointment = Appointment::factory()->create([
        'staff_id' => $staff->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::APPROVED->value,
    ]);

    $serviceInstance = app(AppointmentReminderService::class);
    $stats = $serviceInstance->sendReminders($targetDate);

    expect($stats['visitor_sent'])->toBe(1)
        ->and($stats['staff_sent'])->toBe(1);

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($visitorUser) {
        if (! $mail->hasTo($visitorUser->email)) {
            return false;
        }

        $html = $mail->render();

        expect($mail->title)->toBe('Pengingat Janji Temu — Besok');
        expect($html)->toContain('Rina Gunawan')
            ->not->toContain('Dr. Hendra Wijaya')
            ->not->toContain('hendra@ditdaya.test')
            ->toContain('Konsultasi Beasiswa Dikti')
            ->toContain('Kantor Direktorat Sumber Daya')
            ->toContain('Lihat Detail Janji Temu')
            ->toContain('kartu identitas');

        return true;
    });
});

test('6. H-1 Appointment reminder for staff renders structured visitor information', function () {
    Mail::fake();

    $staffUser = User::factory()->create(['name' => 'Dr. Hendra Wijaya', 'email' => 'hendra@ditdaya.test']);
    $staff = Staff::factory()->create(['name' => 'Dr. Hendra Wijaya', 'email' => 'hendra@ditdaya.test', 'user_id' => $staffUser->id]);

    $visitorUser = User::factory()->create(['name' => 'Rina Gunawan', 'email' => 'rina@univ.test']);
    $visitor = Visitor::factory()->create([
        'user_id' => $visitorUser->id,
        'name' => 'Rina Gunawan',
        'email' => 'rina@univ.test',
        'institution_name' => 'Universitas Indonesia',
    ]);

    $service = Service::factory()->create(['name' => 'Konsultasi Beasiswa Dikti']);

    $targetDate = Carbon::today()->addDay()->setTime(14, 0);

    Appointment::factory()->create([
        'staff_id' => $staff->id,
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'scheduled_at' => $targetDate,
        'status' => AppointmentStatus::APPROVED->value,
    ]);

    $serviceInstance = app(AppointmentReminderService::class);
    $serviceInstance->sendReminders($targetDate);

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($staffUser) {
        if (! $mail->hasTo($staffUser->email)) {
            return false;
        }

        $html = $mail->render();

        expect($mail->title)->toBe('Pengingat Janji Temu — Besok');
        expect($html)->toContain('Dr. Hendra Wijaya')
            ->toContain('Rina Gunawan')
            ->toContain('Universitas Indonesia')
            ->toContain('Konsultasi Beasiswa Dikti')
            ->toContain('Buka Detail Janji Temu');

        return true;
    });
});

test('7. Operational staff notification on visit and appointment creation renders properly', function () {
    Mail::fake();

    $staffUser = User::factory()->create(['name' => 'Petugas Pelayanan', 'email' => 'petugas@ditdaya.test']);
    $staff = Staff::factory()->create(['name' => 'Petugas Pelayanan', 'email' => 'petugas@ditdaya.test', 'user_id' => $staffUser->id]);

    $notificationService = app(NotificationService::class);

    $notificationService->notifyStaff(
        $staff,
        NotificationService::TYPE_APPOINTMENT_CREATED,
        'Janji Temu Baru',
        'Budi Santoso telah mengajukan janji temu baru.',
        'http://localhost:8000/appointments/1',
        'Tinjau Janji Temu',
        [
            'Pengunjung' => 'Budi Santoso',
            'Layanan' => 'Layanan Kenaikan Pangkat',
        ],
    );

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($staffUser) {
        expect($mail->hasTo($staffUser->email))->toBeTrue();
        expect($mail->subject)->toBe('Janji Temu Baru');

        $html = $mail->render();
        expect($html)->toContain('Budi Santoso')
            ->toContain('Layanan Kenaikan Pangkat')
            ->toContain('Tinjau Janji Temu');

        return true;
    });
});
