<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Notifications\DatabaseNotification;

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
        'id' => (string) \Illuminate\Support\Str::uuid(),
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
        'id' => (string) \Illuminate\Support\Str::uuid(),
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
        'id' => (string) \Illuminate\Support\Str::uuid(),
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

    DatabaseNotification::forceCreate(['id' => (string) \Illuminate\Support\Str::uuid(), ...$base]);
    $second = DatabaseNotification::forceCreate(['id' => (string) \Illuminate\Support\Str::uuid(), ...$base]);
    DatabaseNotification::forceCreate(['id' => (string) \Illuminate\Support\Str::uuid(), ...$base]);

    $this->actingAs($targetUser)
        ->post(route('notifications.read', $second));

    expect($targetUser->fresh()->unreadNotifications()->count())->toBe(2);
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
