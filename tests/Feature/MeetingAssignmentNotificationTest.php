<?php

use App\Enums\RoleName;
use App\Mail\NotificationMail;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\MeetingAssignmentService;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed();
    Mail::fake();
});

function createAssignmentActor(RoleName $role = RoleName::ADMINISTRATOR): User
{
    $user = User::factory()->create();
    $user->assignRole($role->value);

    return $user;
}

function createEligibleTeamWithStaff(Service $service, Staff ...$staff): Team
{
    $team = Team::factory()->create(['name' => 'Tim Kerja Layanan Terpadu', 'is_active' => true]);
    $team->services()->attach($service, ['id' => Str::uuid(), 'is_active' => true]);
    foreach ($staff as $member) {
        $team->staff()->attach($member, ['id' => Str::uuid(), 'is_active' => true, 'joined_at' => now()]);
        if (! $member->services()->whereKey($service->id)->exists()) {
            $member->services()->attach($service->id);
        }
    }

    TeamAttendance::factory()->create([
        'team_id' => $team,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    return $team;
}

test('assignment notifications contain full details for visit and appointment', function () {
    $actor = createAssignmentActor(RoleName::ADMINISTRATOR);
    $service = Service::factory()->create(['name' => 'Layanan Verifikasi Ijazah']);

    $staffUser = User::factory()->create(['name' => 'Staff Penerima', 'email' => 'penerima@example.com']);
    $staff = Staff::factory()->create(['user_id' => $staffUser->id, 'name' => 'Staff Penerima', 'is_active' => true]);
    $team = createEligibleTeamWithStaff($service, $staff);

    $visitor = Visitor::factory()->create(['name' => 'Budi Santoso']);
    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'staff_id' => null,
        'team_id' => null,
        'queue_type' => 'walk_in',
        'queue_number' => 5,
        'queue_date' => now('Asia/Jakarta')->toDateString(),
    ]);

    app(MeetingAssignmentService::class)->assign($visit, $team, $staff, $actor, 'Penugasan awal verifikasi');

    // Database notification record created
    $dbNotification = $staffUser->notifications()->where('type', NotificationService::TYPE_MEETING_ASSIGNED)->first();
    expect($dbNotification)->not->toBeNull();
    expect($dbNotification->data['title'])->toBe('Pertemuan Ditugaskan kepada Anda');

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($staff, $team) {
        $mail->build();
        $details = $mail->viewData['details'] ?? null;
        expect($details)->not->toBeNull();
        expect($details['Referensi'])->toBe("A-{$team->code}-05");
        expect($details['Pengunjung'])->toBe('Budi Santoso');
        expect($details['Layanan'])->toBe('Layanan Verifikasi Ijazah');
        expect($details['Tim Kerja'])->toBe($team->name);
        expect($details['Pegawai Ditugaskan'])->toBe($staff->name);
        expect($details['Alasan'])->toBe('Penugasan awal verifikasi');

        return true;
    });

    // Test for Appointment
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'staff_id' => null,
        'team_id' => null,
        'scheduled_at' => now('Asia/Jakarta')->addDays(2)->setTime(10, 0),
    ]);

    Mail::fake();
    app(MeetingAssignmentService::class)->assign($appointment, $team, $staff, $actor, 'Penugasan janji temu');

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($appointment, $staff, $team) {
        $mail->build();
        $details = $mail->viewData['details'] ?? null;
        expect($details)->not->toBeNull();
        expect($details['Referensi'])->toBe('B-'.strtoupper(substr($appointment->id, 0, 8)));
        expect($details['Pengunjung'])->toBe('Budi Santoso');
        expect($details['Tim Kerja'])->toBe($team->name);
        expect($details['Pegawai Ditugaskan'])->toBe($staff->name);
        expect($details['Alasan'])->toBe('Penugasan janji temu');

        return true;
    });
});

test('reassignment notifies both previous and new staff with reason and disposition details', function () {
    $actor = createAssignmentActor(RoleName::ADMINISTRATOR);
    $service = Service::factory()->create(['name' => 'Layanan Sertifikasi']);

    $prevUser = User::factory()->create(['name' => 'Pegawai Lama', 'email' => 'lama@example.com']);
    $prevStaff = Staff::factory()->create(['user_id' => $prevUser->id, 'name' => 'Pegawai Lama', 'is_active' => true]);

    $newUser = User::factory()->create(['name' => 'Pegawai Baru', 'email' => 'baru@example.com']);
    $newStaff = Staff::factory()->create(['user_id' => $newUser->id, 'name' => 'Pegawai Baru', 'is_active' => true]);

    $team = createEligibleTeamWithStaff($service, $prevStaff, $newStaff);
    $visitor = Visitor::factory()->create(['name' => 'Siti Rahma']);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'staff_id' => null,
        'team_id' => null,
        'queue_type' => 'walk_in',
        'queue_number' => 2,
    ]);

    // Initial assignment
    app(MeetingAssignmentService::class)->assign($visit, $team, $prevStaff, $actor);
    Mail::fake();

    // Reassignment
    app(MeetingAssignmentService::class)->assign($visit->fresh(), $team, $newStaff, $actor, 'Beban kerja penuh dialihkan ke rekan');

    // Previous staff receives unassigned notification
    $prevDbNotif = $prevUser->notifications()->where('type', NotificationService::TYPE_MEETING_UNASSIGNED)->first();
    expect($prevDbNotif)->not->toBeNull();
    expect($prevDbNotif->data['title'])->toBe('Penugasan Pertemuan Diubah');

    // New staff receives assigned notification
    $newDbNotif = $newUser->notifications()->where('type', NotificationService::TYPE_MEETING_ASSIGNED)->first();
    expect($newDbNotif)->not->toBeNull();
    expect($newDbNotif->data['title'])->toBe('Pertemuan Ditugaskan kepada Anda');

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($newStaff, $team) {
        $mail->build();
        if ($mail->hasTo('lama@example.com')) {
            $details = $mail->viewData['details'] ?? [];
            expect($details['Alasan'])->toBe('Beban kerja penuh dialihkan ke rekan');
            expect($details['Pegawai Ditugaskan'])->toBe($newStaff->name);
            expect($details['Tim Kerja'])->toBe($team->name);

            return true;
        }

        return false;
    });

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) use ($newStaff, $team) {
        $mail->build();
        if ($mail->hasTo('baru@example.com')) {
            $details = $mail->viewData['details'] ?? [];
            expect($details['Alasan'])->toBe('Beban kerja penuh dialihkan ke rekan');
            expect($details['Pegawai Ditugaskan'])->toBe($newStaff->name);
            expect($details['Tim Kerja'])->toBe($team->name);

            return true;
        }

        return false;
    });
});
test('unassignment notifies previous staff with reason and disposition details', function () {
    $actor = createAssignmentActor(RoleName::ADMINISTRATOR);
    $service = Service::factory()->create(['name' => 'Layanan Verifikasi']);
    $prevUser = User::factory()->create(['name' => 'Pegawai Lepas', 'email' => 'lepas@example.com']);
    $prevStaff = Staff::factory()->create(['user_id' => $prevUser->id, 'name' => 'Pegawai Lepas', 'is_active' => true]);
    $team = createEligibleTeamWithStaff($service, $prevStaff);
    $visitor = Visitor::factory()->create(['name' => 'Ahmad Fauzi']);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'staff_id' => null,
        'team_id' => null,
        'queue_type' => 'walk_in',
        'queue_number' => 3,
    ]);

    app(MeetingAssignmentService::class)->assign($visit, $team, $prevStaff, $actor);
    Mail::fake();

    app(MeetingAssignmentService::class)->unassign($visit, $actor, 'Petugas berhalangan dinas luar');

    $prevDbNotif = $prevUser->notifications()->where('type', NotificationService::TYPE_MEETING_UNASSIGNED)->first();
    expect($prevDbNotif)->not->toBeNull();
    expect($prevDbNotif->data['title'])->toBe('Penugasan Pertemuan Diubah');

    Mail::assertSent(NotificationMail::class, function (NotificationMail $mail) {
        $mail->build();
        $details = $mail->viewData['details'] ?? [];
        expect($details['Alasan'])->toBe('Petugas berhalangan dinas luar');
        expect($details['Pegawai Ditugaskan'])->toBe('-');
        expect($details['Referensi'])->toBe('A-03');

        return true;
    });
});

test('actor is not notified when they assign or reassign meeting to themselves', function () {
    $actorUser = createAssignmentActor(RoleName::ADMINISTRATOR);
    $actorStaff = Staff::factory()->create(['user_id' => $actorUser->id, 'name' => $actorUser->name, 'is_active' => true]);
    $service = Service::factory()->create();
    $team = createEligibleTeamWithStaff($service, $actorStaff);

    $visit = Visit::factory()->create([
        'service_id' => $service->id,
        'staff_id' => null,
        'team_id' => null,
    ]);

    app(MeetingAssignmentService::class)->assign($visit, $team, $actorStaff, $actorUser);

    expect($actorUser->notifications()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('rolled back transaction produces no notifications', function () {
    $actor = createAssignmentActor(RoleName::ADMINISTRATOR);
    $service = Service::factory()->create();
    $staffUser = User::factory()->create(['email' => 'target@example.com']);
    $staff = Staff::factory()->create(['user_id' => $staffUser->id, 'is_active' => true]);
    $team = createEligibleTeamWithStaff($service, $staff);

    $visit = Visit::factory()->create([
        'service_id' => $service->id,
        'staff_id' => null,
        'team_id' => null,
    ]);

    try {
        DB::transaction(function () use ($visit, $team, $staff, $actor) {
            app(MeetingAssignmentService::class)->assign($visit, $team, $staff, $actor);
            throw new RuntimeException('Database failure simulation');
        });
    } catch (RuntimeException $e) {
        // Handled
    }

    expect($visit->fresh()->staff_id)->toBeNull();
    expect($visit->fresh()->team_id)->toBeNull();
    expect($staffUser->notifications()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('authorization: admin has full team management while front office has read only access and staff is scoped', function () {
    $admin = createAssignmentActor(RoleName::ADMINISTRATOR);
    $frontOffice = createAssignmentActor(RoleName::FRONT_OFFICE);
    $staffUser = createAssignmentActor(RoleName::STAFF);
    $team = Team::factory()->create(['code' => 'TEST-TEAM', 'name' => 'Tim Verifikasi']);

    // Admin can see teams index with manage capability
    $adminResponse = $this->actingAs($admin)->get(route('teams.index'));
    $adminResponse->assertOk();
    $adminResponse->assertInertia(fn (Assert $page) => $page
        ->component('teams/index')
        ->where('can.create', true)
        ->where('can.update', true)
    );

    // Front Office can view teams index with read-only flags
    $foResponse = $this->actingAs($frontOffice)->get(route('teams.index'));
    $foResponse->assertOk();
    $foResponse->assertInertia(fn (Assert $page) => $page
        ->component('teams/index')
        ->where('can.create', false)
        ->where('can.update', false)
    );

    // Front office can view show page
    $this->actingAs($frontOffice)->get(route('teams.show', $team))->assertOk();

    // Front office cannot create, update, or delete teams
    $this->actingAs($frontOffice)->post(route('teams.store'), [
        'code' => 'NEW-CODE',
        'name' => 'Tim Baru',
        'is_active' => true,
        'staff_ids' => [],
        'service_ids' => [],
    ])->assertForbidden();

    $this->actingAs($frontOffice)->put(route('teams.update', $team), [
        'code' => 'UPDATED',
        'name' => 'Tim Update',
        'is_active' => true,
        'staff_ids' => [],
        'service_ids' => [],
    ])->assertForbidden();

    $this->actingAs($frontOffice)->delete(route('teams.destroy', $team))->assertForbidden();

    // Inertia shared can permissions
    $this->actingAs($admin)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.can.manageTeams', true)
        );

    $this->actingAs($frontOffice)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.can.manageTeams', true)
        );

    $this->actingAs($staffUser)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.can.manageTeams', false)
        );
});
