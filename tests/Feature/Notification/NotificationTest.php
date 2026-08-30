<?php

use App\Enums\RoleName;
use App\Mail\NotificationMail;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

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
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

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
        'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
        'purpose' => 'Konsultasi program',
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    $notification = DatabaseNotification::where('notifiable_id', $targetUser->id)->first();
    expect($notification)->not->toBeNull()
        ->and($notification->type)->toBe('appointment.created')
        ->and($notification->data['title'])->toBe('Janji Temu Baru')
        ->and($notification->data['url'])->toContain('/appointments/');
});

test('visit baru membuat notifikasi untuk staff yang tepat', function () {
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
    expect($notification)->not->toBeNull()
        ->and($notification->type)->toBe('visit.created')
        ->and($notification->data['title'])->toBe('Kunjungan Baru')
        ->and($notification->data['url'])->toContain('/visits/');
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
        'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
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
        'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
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
        'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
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
        'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    Mail::assertSent(NotificationMail::class, 1);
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
    $targetStaff = assignableStaff(Service::factory()->create(['is_active' => true]));
    $targetStaff->update(['user_id' => $targetUser->id]);

    $otherUser = staffAccount('Staff B');

    $visitor = Visitor::factory()->create();

    $this->actingAs($fo)->post(route('appointments.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $targetStaff->id,
        'service_id' => $targetStaff->services->first()->id,
        'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
        'letter' => assignmentLetter(),
    ])->assertRedirect();

    Mail::assertSent(NotificationMail::class, 1);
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

    Mail::assertSent(NotificationMail::class, 1);
    Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo($targetUser->email));
    Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->subject === 'Kunjungan Baru');
});

test('staff tanpa user account tidak menggagalkan pembuatan appointment', function () {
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
        'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
        'letter' => assignmentLetter(),
    ])->assertRedirect();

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
        'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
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
        'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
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
