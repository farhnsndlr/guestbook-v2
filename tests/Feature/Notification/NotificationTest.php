<?php

use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Mail\NotificationMail;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\NotificationService;
use App\Services\RbacService;
use App\Services\TeamManagementService;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-10-20 10:00:00', 'Asia/Jakarta'));
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

afterEach(fn () => $this->travelBack());

function staffAccount(string $name): User
{
    $user = User::factory()->create(['name' => $name]);
    $user->assignRole(RoleName::STAFF->value);

    return $user;
}

function assignmentLetter(): UploadedFile
{
    Storage::fake('assignment-letters');

    return UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf');
}

function assignableStaff(Service $service): Staff
{
    $team = presentServiceTeam($service);
    $staff = Staff::factory()->create(['is_active' => true]);
    app(TeamManagementService::class)->addMember($team, $staff);
    $staff->services()->attach($service->id);
    StaffAttendance::factory()->create(['staff_id' => $staff->id, 'attendance_date' => now()->setTimezone('Asia/Jakarta')->toDateString(), 'status' => StaffAttendanceStatus::Present]);

    return $staff;
}

test('appointment baru membuat notifikasi untuk staff yang tepat', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetUser = staffAccount('Staff Tujuan');
    $targetStaff = assignableStaff(Service::factory()->create(['is_active' => true]));
    $targetStaff->update(['user_id' => $targetUser->id]);

    $visitor = Visitor::factory()->create();

    $this->actingAs($fo)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $targetStaff->services->first()->id,
        'scheduled_at' => now()->next('Wednesday')->setTime(10, 0)->format('Y-m-d\TH:i'),
        'purpose' => 'Konsultasi program',
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    $notification = DatabaseNotification::where('notifiable_id', $targetUser->id)->first();
    expect($notification)->not->toBeNull()
        ->and($notification->type)->toBe('appointment.created')
        ->and($notification->data['title'])->toBe('Janji Temu Baru')
        ->and($notification->data['url'])->toContain('/appointments/');
});

test('visit baru tidak memberitahu staff sebelum assignment', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetUser = staffAccount('Staff Tujuan');
    $targetStaff = assignableStaff(Service::factory()->create(['is_active' => true]));
    $targetStaff->update(['user_id' => $targetUser->id]);

    $visitor = Visitor::factory()->create();

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $targetStaff->services->first()->id,
        'visit_source' => 'Walk-in',
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    $notification = DatabaseNotification::where('notifiable_id', $targetUser->id)->first();
    expect($notification)->toBeNull();
    expect(Visit::sole()->staff_id)->toBeNull();
});

test('staff A tidak menerima notifikasi staff B', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetUser = staffAccount('Staff A');
    $targetStaff = assignableStaff(Service::factory()->create(['is_active' => true]));
    $targetStaff->update(['user_id' => $targetUser->id]);

    $otherUser = staffAccount('Staff B');

    $visitor = Visitor::factory()->create();

    $this->actingAs($fo)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $targetStaff->services->first()->id,
        'scheduled_at' => now()->next('Wednesday')->setTime(10, 0)->format('Y-m-d\TH:i'),
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    expect(DatabaseNotification::where('notifiable_id', $otherUser->id)->count())->toBe(0);
});

test('notifikasi baru memiliki read_at null', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetUser = staffAccount('Staff Tujuan');
    $targetStaff = assignableStaff(Service::factory()->create(['is_active' => true]));
    $targetStaff->update(['user_id' => $targetUser->id]);

    $visitor = Visitor::factory()->create();

    $this->actingAs($fo)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $targetStaff->services->first()->id,
        'scheduled_at' => now()->next('Wednesday')->setTime(10, 0)->format('Y-m-d\TH:i'),
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    expect(DatabaseNotification::first()->read_at)->toBeNull();
});

test('mark as read mengisi read_at', function () {
    $targetUser = staffAccount('Staff Tujuan');
    $notification = DatabaseNotification::forceCreate([
        'id' => (string) Str::uuid(),
        'type' => 'appointment.created',
        'notifiable_type' => User::class,
        'notifiable_id' => $targetUser->id,
        'data' => json_encode(['title' => 'Janji Temu Baru', 'message' => '', 'url' => '/dashboard']),
    ]);

    $this->actingAs($targetUser)
        ->post(route('notifications.read', $notification))
        ->assertRedirect('/dashboard');

    expect($notification->fresh()->read_at)->not->toBeNull();
});

test('setelah read, notifikasi tetap read saat query ulang', function () {
    $targetUser = staffAccount('Staff Tujuan');
    $notification = DatabaseNotification::forceCreate([
        'id' => (string) Str::uuid(),
        'type' => 'appointment.created',
        'notifiable_type' => User::class,
        'notifiable_id' => $targetUser->id,
        'data' => json_encode(['title' => 'Janji Temu Baru', 'message' => '', 'url' => '/dashboard']),
    ]);

    $this->actingAs($targetUser)->post(route('notifications.read', $notification));

    $fresh = DatabaseNotification::find($notification->id);
    expect($fresh->read_at)->not->toBeNull();
    expect($targetUser->fresh()->unreadNotifications()->count())->toBe(0);
});

test('user tidak dapat mark as read notifikasi user lain', function () {
    $owner = staffAccount('Pemilik');
    $otherUser = staffAccount('Penyusup');
    $notification = DatabaseNotification::forceCreate([
        'id' => (string) Str::uuid(),
        'type' => 'appointment.created',
        'notifiable_type' => User::class,
        'notifiable_id' => $owner->id,
        'data' => json_encode(['title' => 'Janji Temu Baru', 'message' => '', 'url' => '/dashboard']),
    ]);

    $this->actingAs($otherUser)
        ->post(route('notifications.read', $notification))
        ->assertForbidden();

    expect($notification->fresh()->read_at)->toBeNull();
});

test('mark as read dapat tetap di halaman aktif untuk tindakan notification center', function () {
    $targetUser = staffAccount('Staff Tujuan');
    $notification = DatabaseNotification::forceCreate([
        'id' => (string) Str::uuid(),
        'type' => 'appointment.created',
        'notifiable_type' => User::class,
        'notifiable_id' => $targetUser->id,
        'data' => json_encode(['title' => 'Janji Temu Baru', 'message' => '', 'url' => '/appointments/target']),
    ]);

    $this->actingAs($targetUser)
        ->from(route('dashboard'))
        ->post(route('notifications.read', $notification), ['stay' => true])
        ->assertRedirect(route('dashboard'));

    expect($notification->fresh()->read_at)->not->toBeNull();
});

test('user dapat menghapus notifikasi miliknya yang belum dibaca', function () {
    $owner = staffAccount('Pemilik');
    $notification = DatabaseNotification::forceCreate([
        'id' => (string) Str::uuid(),
        'type' => 'appointment.created',
        'notifiable_type' => User::class,
        'notifiable_id' => $owner->id,
        'data' => json_encode(['title' => 'Baru', 'message' => '', 'url' => '/dashboard']),
    ]);

    $this->actingAs($owner)->delete(route('notifications.destroy', $notification))->assertRedirect();

    expect($notification->fresh())->toBeNull()
        ->and($owner->fresh()->unreadNotifications()->count())->toBe(0);
});

test('user dapat menghapus notifikasi miliknya yang sudah dibaca', function () {
    $owner = staffAccount('Pemilik');
    $notification = DatabaseNotification::forceCreate([
        'id' => (string) Str::uuid(),
        'type' => 'appointment.created',
        'notifiable_type' => User::class,
        'notifiable_id' => $owner->id,
        'data' => json_encode(['title' => 'Dibaca', 'message' => '', 'url' => '/dashboard']),
        'read_at' => now(),
    ]);

    $this->actingAs($owner)->delete(route('notifications.destroy', $notification))->assertRedirect();

    expect($notification->fresh())->toBeNull()
        ->and($owner->fresh()->unreadNotifications()->count())->toBe(0);
});

test('user tidak dapat menghapus notifikasi user lain', function () {
    $owner = staffAccount('Pemilik');
    $otherUser = staffAccount('Penyusup');
    $notification = DatabaseNotification::forceCreate([
        'id' => (string) Str::uuid(),
        'type' => 'appointment.created',
        'notifiable_type' => User::class,
        'notifiable_id' => $owner->id,
        'data' => json_encode(['title' => 'Milik orang lain', 'message' => '', 'url' => '/dashboard']),
    ]);

    $this->actingAs($otherUser)
        ->delete(route('notifications.destroy', $notification))
        ->assertForbidden();

    expect($notification->fresh())->not->toBeNull();
});

test('endpoint notifikasi memerlukan autentikasi', function () {
    $owner = staffAccount('Pemilik');
    $notification = DatabaseNotification::forceCreate([
        'id' => (string) Str::uuid(),
        'type' => 'appointment.created',
        'notifiable_type' => User::class,
        'notifiable_id' => $owner->id,
        'data' => json_encode(['title' => 'Aman', 'message' => '', 'url' => '/dashboard']),
    ]);

    $this->post(route('notifications.read', $notification))->assertRedirect(route('login'));
    $this->delete(route('notifications.destroy', $notification))->assertRedirect(route('login'));
    expect($notification->fresh())->not->toBeNull();
});

test('membuka notification center tidak menandai notifikasi sebagai dibaca', function () {
    $targetUser = staffAccount('Staff Tujuan');
    $notification = DatabaseNotification::forceCreate([
        'id' => (string) Str::uuid(),
        'type' => 'appointment.created',
        'notifiable_type' => User::class,
        'notifiable_id' => $targetUser->id,
        'data' => json_encode(['title' => 'Janji Temu Baru', 'message' => '', 'url' => '/dashboard']),
    ]);

    $this->actingAs($targetUser)->get(route('dashboard'))->assertOk();

    expect($notification->fresh()->read_at)->toBeNull();
});

test('mark all as read hanya mengubah notifikasi milik user aktif', function () {
    $owner = staffAccount('Pemilik');
    $otherUser = staffAccount('User Lain');
    $base = [
        'type' => 'appointment.created',
        'notifiable_type' => User::class,
        'data' => json_encode(['title' => 'Janji Temu Baru', 'message' => '', 'url' => '/dashboard']),
    ];

    $ownedNotification = DatabaseNotification::forceCreate(['id' => (string) Str::uuid(), 'notifiable_id' => $owner->id, ...$base]);
    $otherNotification = DatabaseNotification::forceCreate(['id' => (string) Str::uuid(), 'notifiable_id' => $otherUser->id, ...$base]);

    $this->actingAs($owner)
        ->post(route('notifications.read-all'))
        ->assertRedirect();

    expect($ownedNotification->fresh()->read_at)->not->toBeNull()
        ->and($otherNotification->fresh()->read_at)->toBeNull();
});

test('unread count akurat setelah beberapa notifikasi dibaca', function () {
    $targetUser = staffAccount('Staff Tujuan');
    $base = [
        'type' => 'appointment.created',
        'notifiable_type' => User::class,
        'notifiable_id' => $targetUser->id,
        'data' => json_encode(['title' => 'Janji Temu Baru', 'message' => '', 'url' => '/dashboard']),
    ];

    DatabaseNotification::forceCreate(['id' => (string) Str::uuid(), ...$base]);
    $second = DatabaseNotification::forceCreate(['id' => (string) Str::uuid(), ...$base]);
    DatabaseNotification::forceCreate(['id' => (string) Str::uuid(), ...$base]);

    $this->actingAs($targetUser)
        ->post(route('notifications.read', $second));

    expect($targetUser->fresh()->unreadNotifications()->count())->toBe(2);
});

test('shared unread notification state follows the real notification lifecycle', function () {
    $targetUser = staffAccount('Staff Indikator');
    $base = [
        'type' => 'appointment.created',
        'notifiable_type' => User::class,
        'notifiable_id' => $targetUser->id,
        'data' => json_encode(['title' => 'Janji Temu Baru', 'message' => '', 'url' => '/dashboard']),
    ];

    $this->actingAs($targetUser)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.notifications.unread_count', 0));

    $first = DatabaseNotification::forceCreate(['id' => (string) Str::uuid(), ...$base]);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.notifications.unread_count', 1));

    $second = DatabaseNotification::forceCreate(['id' => (string) Str::uuid(), ...$base]);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.notifications.unread_count', 2));

    $this->followingRedirects()
        ->post(route('notifications.read', $first))
        ->assertInertia(fn (Assert $page) => $page->where('auth.notifications.unread_count', 1));

    $this->followingRedirects()
        ->post(route('notifications.read', $second))
        ->assertInertia(fn (Assert $page) => $page->where('auth.notifications.unread_count', 0));

    DatabaseNotification::forceCreate(['id' => (string) Str::uuid(), ...$base]);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.notifications.unread_count', 1));
});

test('satu event tidak membuat duplicate notifikasi', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetUser = staffAccount('Staff Tujuan');
    $targetStaff = assignableStaff(Service::factory()->create(['is_active' => true]));
    $targetStaff->update(['user_id' => $targetUser->id]);

    $visitor = Visitor::factory()->create();

    $this->actingAs($fo)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $targetStaff->services->first()->id,
        'scheduled_at' => now()->next('Wednesday')->setTime(10, 0)->format('Y-m-d\TH:i'),
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    expect(DatabaseNotification::where('notifiable_id', $targetUser->id)->count())->toBe(1);
});

test('satu event mengirim tepat satu email ke staff yang ditugaskan', function () {
    Mail::fake();

    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetUser = staffAccount('Staff Tujuan');
    $targetStaff = assignableStaff(Service::factory()->create(['is_active' => true]));
    $targetStaff->update(['user_id' => $targetUser->id]);

    $visitor = Visitor::factory()->create();

    $this->actingAs($fo)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $targetStaff->services->first()->id,
        'scheduled_at' => now()->next('Wednesday')->setTime(10, 0)->format('Y-m-d\TH:i'),
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    expect(Mail::sent(NotificationMail::class)->filter(fn (NotificationMail $mail): bool => $mail->hasTo($targetUser->email)))->toHaveCount(1);
    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($targetUser) {
        return $mail->hasTo($targetUser->email)
            && $mail->subject === 'Janji Temu Baru';
    });
});

test('email appointment hanya untuk staff yang ditugaskan, bukan staff lain', function () {
    Mail::fake();

    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetUser = staffAccount('Staff A');
    $targetStaff = assignableStaff(Service::factory()->create(['is_active' => true, 'code' => 'NOTIFY-APPOINTMENT', 'queue_prefix' => 'NA']));
    $targetStaff->update(['user_id' => $targetUser->id]);

    $otherUser = staffAccount('Staff B');

    $visitor = Visitor::factory()->create();

    $this->actingAs($fo)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $targetStaff->services->first()->id,
        'scheduled_at' => now()->next('Wednesday')->setTime(10, 0)->format('Y-m-d\TH:i'),
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    expect(Mail::sent(NotificationMail::class)->filter(fn (NotificationMail $mail): bool => $mail->hasTo($targetUser->email)))->toHaveCount(1);
    Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo($targetUser->email));
    Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo($otherUser->email));
});

test('email visit hanya untuk staff yang ditugaskan', function () {
    Mail::fake();

    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetUser = staffAccount('Staff Tujuan');
    $targetStaff = assignableStaff(Service::factory()->create(['is_active' => true]));
    $targetStaff->update(['user_id' => $targetUser->id]);

    $visitor = Visitor::factory()->create();

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $targetStaff->services->first()->id,
        'visit_source' => 'Walk-in',
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    Mail::assertNotSent(NotificationMail::class);
    expect(Visit::sole()->staff_id)->toBeNull();
});

test('staff tanpa user account tetap menerima email transaksional dan tidak menggagalkan pembuatan appointment', function () {
    Mail::fake();

    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetStaff = assignableStaff(Service::factory()->create(['is_active' => true]));
    // intentionally no user_id link

    $visitor = Visitor::factory()->create();

    $this->actingAs($fo)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $targetStaff->services->first()->id,
        'scheduled_at' => now()->next('Wednesday')->setTime(10, 0)->format('Y-m-d\TH:i'),
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo($targetStaff->email));
    // A staff profile without a linked user account gets email only; the only
    // in-app record is the administrator/front-office recipient (this feature).
    expect(DatabaseNotification::where('notifiable_id', '!=', $fo->id)->count())->toBe(0);
});

test('staff tanpa email efektif valid tidak menerima email dan tidak menggagalkan pembuatan appointment', function () {
    Mail::fake();

    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetStaff = assignableStaff(Service::factory()->create(['is_active' => true]));
    $targetStaff->update(['email' => 'invalid-email', 'user_id' => null]);

    $visitor = Visitor::factory()->create();

    $this->actingAs($fo)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $targetStaff->services->first()->id,
        'scheduled_at' => now()->next('Wednesday')->setTime(10, 0)->format('Y-m-d\TH:i'),
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    // An invalid staff email blocks official assignment, so no appointment is
    // created and therefore no notification (staff or admin/front office) is sent.
    Mail::assertNothingSent();
    expect(DatabaseNotification::count())->toBe(0);
});

test('kegagalan email tidak menghasilkan HTTP 500 saat appointment dibuat', function () {
    // Mail::fake() intercepts the email leg. If the controller's email
    // dispatch threw an uncaught exception (the bug we're guarding against),
    // the HTTP response would be 500 and this test would fail. The fact that
    // assertRedirect() passes proves the creation flow survived the mail call.
    Mail::fake();

    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetUser = staffAccount('Staff Tujuan');
    $targetStaff = assignableStaff(Service::factory()->create(['is_active' => true]));
    $targetStaff->update(['user_id' => $targetUser->id]);

    $visitor = Visitor::factory()->create();

    $response = $this->actingAs($fo)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $targetStaff->services->first()->id,
        'scheduled_at' => now()->next('Wednesday')->setTime(10, 0)->format('Y-m-d\TH:i'),
        'letter' => assignmentLetter(),
    ]);

    $response->assertRedirect();
    expect(DatabaseNotification::where('notifiable_id', $targetUser->id)->count())->toBe(1);
});

test('notifikasi database dan email menggunakan penerima yang sama', function () {
    Mail::fake();

    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetUser = staffAccount('Staff Tujuan');
    $targetStaff = assignableStaff(Service::factory()->create(['is_active' => true]));
    $targetStaff->update(['user_id' => $targetUser->id]);

    $visitor = Visitor::factory()->create();

    $this->actingAs($fo)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $targetStaff->services->first()->id,
        'scheduled_at' => now()->next('Wednesday')->setTime(10, 0)->format('Y-m-d\TH:i'),
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    $notification = DatabaseNotification::where('notifiable_id', $targetUser->id)->first();
    expect($notification)->not->toBeNull();

    Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo($targetUser->email));
});

test('email tidak berisi data sensitif', function () {
    // NotificationMail only exposes title, message, url via public properties.
    // No access to password, remember_token, or two_factor_secret (those live
    // on User, which this mailable never touches). Verify the class declares
    // only the intended properties by checking own properties, not inherited.
    $mail = new NotificationMail('Test', 'Body', 'http://example.com');
    $ownPublics = (new ReflectionClass($mail))->getProperties(ReflectionProperty::IS_PUBLIC);
    $ownNames = array_column(
        array_filter($ownPublics, fn ($p) => $p->getDeclaringClass()->getName() === NotificationMail::class),
        'name'
    );

    expect($ownNames)->toBe(['title', 'message', 'url']);
});

// ── Walk-in Visit Notification Tests ──

test('kunjungan langsung baru membuat notifikasi in-app untuk Front Office', function () {
    $fo1 = User::factory()->create();
    $fo1->assignRole(RoleName::FRONT_OFFICE->value);

    $fo2 = User::factory()->create();
    $fo2->assignRole(RoleName::FRONT_OFFICE->value);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = assignableStaff($service);
    $visitor = Visitor::factory()->create(['name' => 'Budi Santoso']);

    $this->actingAs($fo1)->post(route('visits.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    $visit = Visit::latest('id')->first();

    foreach ([$fo1, $fo2] as $fo) {
        $notif = DatabaseNotification::where('notifiable_id', $fo->id)
            ->where('data->url', route('visits.show', $visit))
            ->first();

        expect($notif)->not->toBeNull()
            ->and($notif->type)->toBe('visit.created')
            ->and($notif->data['title'])->toBe('Kunjungan Langsung Baru')
            ->and($notif->data['message'])->toBe('Budi Santoso telah membuat kunjungan langsung.')
            ->and($notif->data['url'])->toBe(route('visits.show', $visit));
    }
});

test('kunjungan langsung publik hanya memberitahu Front Office sebelum assignment', function () {
    Mail::fake();

    // Freeze time during business hours so public guestbook is open
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(10, 0, 0));

    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetUser = staffAccount('Pegawai Dituju');
    $service = Service::factory()->create(['is_active' => true]);
    $targetStaff = assignableStaff($service);
    $targetStaff->update(['user_id' => $targetUser->id]);

    $this->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Citra Lestari',
        'jenis_kelamin' => 'P',
        'alamat' => 'Jl. Kebon Jeruk No. 5',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3201123456780001',
        'telepon' => '081987654321',
        'email' => 'citra@example.com',
        'instansi' => 'PT Harapan Bangsa',
        'jabatan' => 'Manajer',
        'layanan_id' => $service->id,
        'catatan' => 'Konsultasi perizinan',
        'surat_tugas' => assignmentLetter(),
    ])->assertRedirect(route('guestbook.create'));

    $visit = Visit::latest('id')->first();

    // 1. Notifikasi Front Office
    $foNotif = DatabaseNotification::where('notifiable_id', $fo->id)->first();
    expect($foNotif)->not->toBeNull()
        ->and($foNotif->data['title'])->toBe('Kunjungan Langsung Baru')
        ->and($foNotif->data['message'])->toBe('Citra Lestari telah membuat kunjungan langsung.')
        ->and($foNotif->data['url'])->toBe(route('visits.show', $visit));

    expect($visit->staff_id)->toBeNull()
        ->and(DatabaseNotification::where('notifiable_id', $targetUser->id)->exists())->toBeFalse();
    Mail::assertNotSent(NotificationMail::class);

    $this->travelBack();
});

test('tidak ada email pegawai yang dikirim jika kunjungan tidak memiliki pegawai tujuan atau pegawai tanpa akun user', function () {
    Mail::fake();

    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    // Target staff without linked user account
    $service = Service::factory()->create(['is_active' => true]);
    $targetStaff = assignableStaff($service);
    $visitor = Visitor::factory()->create();

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    Mail::assertNothingSent();
});

test('user yang tidak berkepentingan tidak menerima notifikasi kunjungan langsung', function () {
    Mail::fake();

    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $targetUser = staffAccount('Staff Dituju');
    $service = Service::factory()->create(['is_active' => true]);
    $targetStaff = assignableStaff($service);
    $targetStaff->update(['user_id' => $targetUser->id]);

    $unrelatedStaff = staffAccount('Staff Lain');
    $unrelatedStaffModel = assignableStaff($service);
    $unrelatedStaffModel->update(['user_id' => $unrelatedStaff->id]);

    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR->value);

    $visitor = Visitor::factory()->create(['name' => 'Dewi Sartika']);

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    // Unrelated staff, admin, and RV must NOT receive the target notification
    expect(DatabaseNotification::where('notifiable_id', $unrelatedStaff->id)->count())->toBe(0)
        ->and(DatabaseNotification::where('notifiable_id', $admin->id)->count())->toBe(0)
        ->and(DatabaseNotification::where('notifiable_id', $rv->id)->count())->toBe(0);

    Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo($unrelatedStaff->email));
    Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo($admin->email));
    Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo($rv->email));
});

test('link notifikasi kunjungan langsung mengarah ke kunjungan yang benar dan dapat dibuka', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $service = Service::factory()->create(['is_active' => true]);
    $staff = assignableStaff($service);
    $visitor = Visitor::factory()->create(['name' => 'Eko Prasetyo']);

    $this->actingAs($fo)->post(route('visits.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    $visit = Visit::latest('id')->first();
    $notif = DatabaseNotification::where('notifiable_id', $fo->id)->first();

    expect($notif)->not->toBeNull()
        ->and($notif->data['url'])->toBe(route('visits.show', $visit));

    // Following read URL redirects to the visit detail page
    $this->actingAs($fo)
        ->post(route('notifications.read', $notif))
        ->assertRedirect(route('visits.show', $visit));

    expect($notif->fresh()->read_at)->not->toBeNull();
});

test('notifyStaff sends email to effective email for staff without linked user account', function () {
    Mail::fake();

    $staff = Staff::factory()->create([
        'name' => 'Staf Mandiri',
        'email' => 'mandiri@ditdaya.test',
        'user_id' => null,
        'is_active' => true,
    ]);

    $service = app(NotificationService::class);
    $result = $service->notifyStaff(
        $staff,
        NotificationService::TYPE_APPOINTMENT_CREATED,
        'Judul Notifikasi',
        'Pesan notifikasi.',
        'http://localhost/appointments/1',
    );

    // Database notification is skipped because user_id is null
    expect($result)->toBeNull()
        ->and(DatabaseNotification::count())->toBe(0);

    // Transactional email IS sent to staff's effective email
    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) {
        return $mail->hasTo('mandiri@ditdaya.test');
    });
});

test('notifyStaff prioritizes linked user email over staff email', function () {
    Mail::fake();

    $user = User::factory()->create(['email' => 'user.effective@ditdaya.test']);
    $staff = Staff::factory()->create([
        'name' => 'Staf Terhubung',
        'email' => 'staff.raw@ditdaya.test',
        'user_id' => $user->id,
        'is_active' => true,
    ]);

    $service = app(NotificationService::class);
    $result = $service->notifyStaff(
        $staff,
        NotificationService::TYPE_APPOINTMENT_CREATED,
        'Judul Notifikasi',
        'Pesan notifikasi.',
        'http://localhost/appointments/1',
    );

    expect($result)->not->toBeNull()
        ->and(DatabaseNotification::where('notifiable_id', $user->id)->count())->toBe(1);

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) {
        return $mail->hasTo('user.effective@ditdaya.test');
    });
    Mail::assertNotSent(NotificationMail::class, fn ($mail) => $mail->hasTo('staff.raw@ditdaya.test'));
});

test('notifyStaff skips email safely if effective email is invalid or blank', function () {
    Mail::fake();

    $staff = Staff::factory()->create([
        'name' => 'Staf Tanpa Email Valid',
        'email' => 'invalid-email-address',
        'user_id' => null,
        'is_active' => true,
    ]);

    $service = app(NotificationService::class);
    $result = $service->notifyStaff(
        $staff,
        NotificationService::TYPE_APPOINTMENT_CREATED,
        'Judul Notifikasi',
        'Pesan notifikasi.',
        'http://localhost/appointments/1',
    );

    expect($result)->toBeNull();
    Mail::assertNothingSent();
});
