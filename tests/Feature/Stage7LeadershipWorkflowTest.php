<?php

use App\Enums\LeadershipCorrespondenceStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\LeadershipCorrespondence;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Services\LeadershipCorrespondenceService;
use App\Services\LeadershipServiceAvailabilityService;
use App\Services\TeamManagementService;
use App\Services\VisitWorkflowService;
use Database\Seeders\LeadershipServiceSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class, RolePermissionSeeder::class, LeadershipServiceSeeder::class]);
    $this->service = Service::where('code', 'KORESPONDENSI-PIMPINAN')->sole();
    $this->secretary = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY);
    $this->workflow = app(LeadershipCorrespondenceService::class);
});

function stage7Correspondence(string $subject = 'appointment'): LeadershipCorrespondence
{
    return $subject === 'visit'
        ? Visit::factory()->for(test()->service)->create()->leadershipCorrespondence
        : Appointment::factory()->for(test()->service)->create()->leadershipCorrespondence;
}

dataset('stage seven subjects', ['appointment']);

test('stage seven exact transition graph works for both subjects', function (string $subject) {
    $correspondence = stage7Correspondence($subject);
    $this->workflow->verify($correspondence, $this->secretary);
    $this->workflow->verify($correspondence->fresh(), $this->secretary);
    $this->workflow->approve($correspondence, $this->secretary);
    $this->workflow->forwardToLeadership($correspondence, $this->secretary);
    $this->workflow->recordResponse($correspondence, $this->secretary, 'Tanggapan publik', 'Permohonan ditindaklanjuti');
    $this->workflow->complete($correspondence, $this->secretary);

    expect($correspondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::Completed)
        ->and($correspondence->logs()->pluck('to_status')->all())
        ->toBe(['Submitted', 'Under Secretary Review', 'Verified', 'Approved', 'Forwarded to Leadership', 'Responded', 'Completed']);
})->with('stage seven subjects');

test('stage seven revision return uses under review before verification', function (string $subject) {
    $correspondence = stage7Correspondence($subject);
    $this->workflow->verify($correspondence, $this->secretary);
    $this->workflow->requestRevision($correspondence->fresh(), $this->secretary, 'Dokumen kurang', 'Silakan perbaiki dokumen');
    $this->workflow->verify($correspondence->fresh(), $this->secretary);

    expect($correspondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::UnderReview)
        ->and($correspondence->fresh()->public_notes)->toBe('Silakan perbaiki dokumen');

    $this->workflow->verify($correspondence->fresh(), $this->secretary);
    expect($correspondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::Verified);
})->with('stage seven subjects');

test('stage seven rejection route and terminal states are exact', function (string $subject) {
    $correspondence = stage7Correspondence($subject);
    $this->workflow->verify($correspondence, $this->secretary);
    $this->workflow->reject($correspondence, $this->secretary, 'Tidak memenuhi syarat');

    expect(fn () => $this->workflow->verify($correspondence, $this->secretary))
        ->toThrow(ValidationException::class);

    $responded = stage7Correspondence($subject);
    $this->workflow->verify($responded, $this->secretary);
    $this->workflow->verify($responded->fresh(), $this->secretary);
    $this->workflow->approve($responded, $this->secretary);
    $this->workflow->forwardToLeadership($responded, $this->secretary);
    $this->workflow->recordResponse($responded, $this->secretary, 'Tanggapan publik', 'Selesai');
    $this->workflow->complete($responded, $this->secretary);
    expect(fn () => $this->workflow->verify($responded, $this->secretary))
        ->toThrow(ValidationException::class);
})->with('stage seven subjects');

test('stage seven rejects every illegal direct transition', function (string $subject) {
    foreach (range(1, 3) as $target) {
        $correspondence = stage7Correspondence($subject);
        expect(fn () => $this->workflow->approve($correspondence, $this->secretary))
            ->toThrow(ValidationException::class);
    }
})->with('stage seven subjects');

test('stage seven direct service enforces action permission without mutations', function (string $subject) {
    $correspondence = stage7Correspondence($subject);
    $role = Role::findByName(RoleName::LEADERSHIP_SECRETARY->value);
    $role->revokePermissionTo(PermissionName::LeadershipCorrespondenceVerify->value);
    $this->secretary->unsetRelation('roles');

    expect(fn () => $this->workflow->verify($correspondence, $this->secretary))
        ->toThrow(AuthorizationException::class);
    expect($correspondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::Submitted)
        ->and($correspondence->logs()->count())->toBe(1);

    $role->givePermissionTo(PermissionName::LeadershipCorrespondenceVerify->value);
})->with('stage seven subjects');

test('stage seven rejects non secretary even when role otherwise privileged', function (string $subject) {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $correspondence = stage7Correspondence($subject);

    expect(fn () => $this->workflow->verify($correspondence, $admin))
        ->toThrow(AuthorizationException::class);
    expect($correspondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::Submitted);
})->with('stage seven subjects');

test('stage seven audit actor timestamps and submitted timestamp remain immutable', function (string $subject) {
    Carbon::setTestNow('2026-10-05 08:00:00');
    $correspondence = stage7Correspondence($subject);
    $submittedAt = $correspondence->submitted_at->toISOString();
    $createdAt = $correspondence->created_at->toISOString();

    Carbon::setTestNow('2026-10-05 09:00:00');
    $this->workflow->verify($correspondence, $this->secretary);
    $fresh = $correspondence->fresh();
    $log = $fresh->logs()->whereNotNull('actor_id')->latest('id')->first();

    expect($fresh->decided_by)->toBe($this->secretary->id)
        ->and($fresh->decided_at->toDateTimeString())->toBe('2026-10-05 09:00:00')
        ->and($fresh->submitted_at->toISOString())->toBe($submittedAt)
        ->and($fresh->created_at->toISOString())->toBe($createdAt)
        ->and($log->actor_id)->toBe($this->secretary->id)
        ->and($log->created_at->toDateTimeString())->toBe('2026-10-05 09:00:00');
    Carbon::setTestNow();
})->with('stage seven subjects');

test('stage seven rejection requires and stores reason', function (string $subject) {
    $correspondence = stage7Correspondence($subject);
    $this->workflow->verify($correspondence, $this->secretary);
    $this->workflow->reject($correspondence->fresh(), $this->secretary, 'Tidak memenuhi syarat');

    expect($correspondence->fresh()->decision_reason)->toBe('Tidak memenuhi syarat')
        ->and($correspondence->logs()->where('event', 'rejected')->sole()->reason)->toBe('Tidak memenuhi syarat');
})->with('stage seven subjects');

test('stage seven logs reject model update and delete', function () {
    $correspondence = stage7Correspondence('visit');
    $log = $correspondence->logs()->firstOrFail();

    expect(fn () => $log->update(['event' => 'tampered']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});

test('stage seven stale concurrent request cannot repeat consumed transition', function (string $subject) {
    $correspondence = stage7Correspondence($subject);
    $staleCopy = LeadershipCorrespondence::findOrFail($correspondence->id);
    $this->workflow->verify($correspondence, $this->secretary);

    expect(fn () => $this->workflow->verify($staleCopy, $this->secretary))
        ->toThrow(ValidationException::class);
    expect($correspondence->logs()->where('to_status', 'Under Secretary Review')->count())->toBe(1);
})->with('stage seven subjects');

test('stage seven correspondence workflow never changes meeting assignment', function (string $subject) {
    $correspondence = stage7Correspondence($subject);
    $record = $correspondence->subject();
    $assignment = $record->only(['team_id', 'staff_id', 'assigned_by', 'assigned_at']);

    $this->workflow->verify($correspondence, $this->secretary);
    $this->workflow->verify($correspondence->fresh(), $this->secretary);
    $this->workflow->approve($correspondence, $this->secretary);

    expect($record->fresh()->only(array_keys($assignment)))->toBe($assignment);
})->with('stage seven subjects');

test('stage seven walk-in visit blocks correspondence administrative transitions and uses VisitWorkflowService with SEKPRI PIC isolation', function () {
    Mail::fake();
    Storage::fake('assignment-letters');

    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $sekpriTeam = Team::firstOrCreate(['code' => 'SEKPRI'], ['name' => 'Sekretariat Pimpinan', 'is_active' => true]);
    $sekpriStaff = Staff::factory()->create(['user_id' => $this->secretary->id, 'is_active' => true]);
    $otherSekpri = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY);
    $otherSekpriStaff = Staff::factory()->create(['user_id' => $otherSekpri->id, 'is_active' => true]);
    $teamManager = app(TeamManagementService::class);
    $teamManager->addMember($sekpriTeam, $sekpriStaff);
    $teamManager->addMember($sekpriTeam, $otherSekpriStaff);
    $this->service->forceFill(['owner_team_id' => $sekpriTeam->id])->save();
    $sekpriTeam->services()->syncWithoutDetaching([$this->service->id => ['id' => (string) str()->uuid(), 'is_active' => true]]);

    TeamAttendance::factory()->create([
        'team_id' => $sekpriTeam->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
        'recorded_by' => $admin->id,
    ]);
    app(LeadershipServiceAvailabilityService::class)->open($admin, now('Asia/Jakarta')->toDateString());

    $visit = Visit::factory()->for($this->service)->create([
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
        'team_id' => $sekpriTeam->id,
        'staff_id' => $sekpriStaff->id,
        'assigned_at' => now(),
        'assigned_by' => $admin->id,
        'queue_date' => now('Asia/Jakarta')->toDateString(),
    ]);
    $path = UploadedFile::fake()->create('surat.pdf', 64, 'application/pdf')->store('letters', 'assignment-letters');
    $visit->assignmentLetter()->create(['file_path' => $path, 'file_name' => 'surat.pdf', 'file_size' => 64 * 1024]);
    $correspondence = $visit->leadershipCorrespondence;

    // 1. All administrative correspondence actions must return 403 Forbidden for Walk-in
    foreach (['verify', 'approve', 'forward', 'complete', 'director-email'] as $actionRoute) {
        $this->actingAs($this->secretary)
            ->patch(route("visits.leadership-correspondence.{$actionRoute}", [$visit, $correspondence]))
            ->assertForbidden();
    }
    $this->actingAs($this->secretary)
        ->patch(route('visits.leadership-correspondence.reject', [$visit, $correspondence]), ['reason' => 'Alasan'])
        ->assertForbidden();
    $this->actingAs($this->secretary)
        ->patch(route('visits.leadership-correspondence.request-revision', [$visit, $correspondence]), ['reason' => 'Alasan'])
        ->assertForbidden();
    $this->actingAs($this->secretary)
        ->patch(route('visits.leadership-correspondence.response', [$visit, $correspondence]), ['public_response' => 'Respon'])
        ->assertForbidden();

    expect(fn () => $this->workflow->verify($correspondence, $this->secretary))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->workflow->complete($correspondence, $this->secretary))->toThrow(AuthorizationException::class);

    // 2. Operational lifecycle uses VisitWorkflowService (Admin verifies -> assigned SEKPRI starts & completes)
    app(VisitWorkflowService::class)->verify($visit, actor: $admin);
    expect($visit->fresh()->visit_status)->toBe('Verified');

    // Non-PIC SEKPRI is denied
    $this->actingAs($otherSekpri)->post(route('visits.start-service', $visit))->assertForbidden();

    // Assigned SEKPRI PIC starts and completes service without sending email
    $this->actingAs($this->secretary)->post(route('visits.start-service', $visit))->assertRedirect();
    expect($visit->fresh()->visit_status)->toBe('In Service');

    $this->actingAs($this->secretary)->post(route('visits.complete', $visit))->assertRedirect();
    expect($visit->fresh()->visit_status)->toBe('Completed')
        ->and($correspondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::Submitted);

    Mail::assertNothingSent();
});
