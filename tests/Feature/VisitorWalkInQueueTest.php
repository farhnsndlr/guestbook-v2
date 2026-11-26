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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

test('legacy visitor queue routes remain unavailable', function () {
    expect(Route::has('visits.enqueue'))->toBeFalse()
        ->and(Route::has('visits.check-in'))->toBeFalse()
        ->and(Route::has('visits.waiting'))->toBeFalse();
});

test('public walk-in remains unassigned and cannot enter service workflow', function () {
    $user = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);
    $service = Service::factory()->create(['is_active' => true]);
    $visit = Visit::factory()->walkIn()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'staff_id' => null,
        'visit_status' => 'Created',
        'queue_number' => null,
    ]);
    $frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);

    $this->actingAs($frontOffice)->post(route('visits.verify', $visit))->assertSessionHas('error');
    $this->post(route('visits.start-service', $visit))->assertSessionHas('error');
    $this->post(route('visits.complete', $visit))->assertSessionHas('error');

    expect($visit->fresh()->visit_status)->toBe('Created')
        ->and($visit->fresh()->staff_id)->toBeNull();
});

test('assigned visit follows active workflow without legacy queue actions', function () {
    Storage::fake('assignment-letters');

    $service = Service::factory()->create(['is_active' => true]);
    $team = Team::factory()->create(['is_active' => true]);
    $team->services()->attach($service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    TeamMembership::factory()->create(['team_id' => $team->id, 'staff_id' => $staff->id, 'is_active' => true]);
    $staff->services()->attach($service);
    TeamAttendance::factory()->create([
        'team_id' => $team->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);
    $frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    $visit = Visit::factory()->walkIn()->create([
        'service_id' => $service->id,
        'team_id' => $team->id,
        'staff_id' => $staff->id,
        'assigned_by' => $frontOffice->id,
        'assigned_at' => now(),
        'visit_status' => 'Created',
    ]);
    $path = "assignment-letters/walkin-{$visit->id}.pdf";
    Storage::disk('assignment-letters')->put($path, 'dummy pdf content');
    $visit->assignmentLetter()->create([
        'file_path' => $path,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 512,
    ]);

    $this->actingAs($frontOffice)->post(route('visits.verify', $visit))->assertRedirect();
    expect($visit->fresh()->visit_status)->toBe('Verified');
});
