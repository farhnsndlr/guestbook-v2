<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

function foVisitSetup(string $status = 'Created'): array
{
    Storage::fake('assignment-letters');

    $assigner = User::factory()->create();
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true, 'code' => 'RECEPTION', 'queue_prefix' => 'VR']);
    $team = Team::factory()->create(['is_active' => true]);
    $team->services()->attach($service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    TeamMembership::factory()->create(['team_id' => $team->id, 'staff_id' => $staff->id, 'is_active' => true]);
    $staff->services()->attach($service->id);
    TeamAttendance::factory()->create([
        'team_id' => $team->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'team_id' => $team->id,
        'staff_id' => $staff->id,
        'assigned_by' => $assigner->id,
        'assigned_at' => now(),
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => $status,
    ]);

    $path = "assignment-letters/visit-{$visit->id}.pdf";
    Storage::disk('assignment-letters')->put($path, 'dummy pdf content');
    $visit->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 512,
    ]);

    return [$visit, $staff, $visitor];
}

function foUser(): User
{
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    return $fo;
}

test('front office can verify a visit', function () {
    [$visit] = foVisitSetup('Created');

    $this->actingAs(foUser())->post(route('visits.verify', $visit))->assertSessionHas('success');
    expect($visit->fresh()->visit_status)->toBe('Verified');
});

test('legacy reception transitions remain unavailable', function () {
    expect(Route::has('visits.check-in'))->toBeFalse()
        ->and(Route::has('visits.waiting'))->toBeFalse();
});

test('front office can start service on a visit', function () {
    [$visit] = foVisitSetup('Waiting');

    $this->actingAs(foUser())->post(route('visits.start-service', $visit))->assertSessionHas('success');
    expect($visit->fresh()->visit_status)->toBe('In Service');
});

test('front office can complete a visit', function () {
    [$visit] = foVisitSetup('In Service');

    $this->actingAs(foUser())->post(route('visits.complete', $visit))->assertSessionHas('success');
    expect($visit->fresh()->visit_status)->toBe('Completed');
});

test('front office cannot edit a visit', function () {
    [$visit] = foVisitSetup('Created');

    $this->actingAs(foUser())->put(route('visits.update', $visit), [
        'staff_id' => $visit->staff_id,
        'service_id' => $visit->service_id,
    ])->assertForbidden();
});

test('front office cannot replace an existing assignment letter', function () {
    [$visit] = foVisitSetup('Created');

    $this->actingAs(foUser())->post(route('visits.letter.upload', $visit), [
        'letter' => UploadedFile::fake()->create('surat.pdf', 512, 'application/pdf'),
    ])->assertForbidden();
});

test('staff assigned to the visit retains full service workflow', function () {
    [$visit, $staff] = foVisitSetup('Waiting');
    $staffUser = User::factory()->create();
    $staffUser->assignRole(RoleName::STAFF->value);
    $staff->update(['user_id' => $staffUser->id]);

    $this->actingAs($staffUser)->post(route('visits.start-service', $visit))->assertSessionHas('success');
    $this->actingAs($staffUser)->post(route('visits.complete', $visit))->assertSessionHas('success');
    expect($visit->fresh()->visit_status)->toBe('Completed');
});

test('staff visit page exposes workflow capabilities without administrative management', function () {
    [$visit, $staff] = foVisitSetup('Waiting');
    $staffUser = User::factory()->create();
    $staffUser->assignRole(RoleName::STAFF->value);
    $staff->update(['user_id' => $staffUser->id]);

    $this->actingAs($staffUser)->get(route('visits.show', $visit))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.update', false)
            ->where('can.delete', false)
            ->where('can.reception', true)
            ->where('can.service', true)
            ->where('transitions.can_start_service', true));

    $this->actingAs($staffUser)->get(route('visits.edit', $visit))->assertForbidden();
    $this->actingAs($staffUser)->post(route('visits.letter.upload', $visit), [
        'letter' => UploadedFile::fake()->create('surat.pdf', 512, 'application/pdf'),
    ])->assertForbidden();
});

test('staff cannot run reception on another staff visit', function () {
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true, 'code' => 'RECEPTION-OTHER', 'queue_prefix' => 'VO']);
    $staffA = Staff::factory()->create(['is_active' => true]);
    $staffB = Staff::factory()->create(['is_active' => true]);
    $staffA->services()->attach($service->id);
    $staffB->services()->attach($service->id);

    $visitB = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staffB->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    $userA = User::factory()->create();
    $userA->assignRole(RoleName::STAFF->value);
    $staffA->update(['user_id' => $userA->id]);

    // P0: staff cannot act on another staff's visit via reception or service.
    $this->actingAs($userA)->post(route('visits.verify', $visitB))->assertForbidden();
    $this->actingAs($userA)->post(route('visits.start-service', $visitB))->assertForbidden();
});
