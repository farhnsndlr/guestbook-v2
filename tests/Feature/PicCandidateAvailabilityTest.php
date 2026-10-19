<?php

use App\Models\Service;
use App\Models\Staff;
use App\Models\TeamAttendance;
use App\Services\AssignmentValidationService;
use App\Services\ServiceAvailabilityService;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
});

test('present handler without eligible pic still makes regular service available', function (): void {
    $service = Service::factory()->create();
    presentServiceTeam($service);
    expect(app(ServiceAvailabilityService::class)->isServiceAvailable($service))->toBeTrue()
        ->and(app(AssignmentValidationService::class)->candidates($service, now('Asia/Jakarta')->toDateString()))->toBeEmpty();
});

test('candidates use team attendance not individual attendance and future booking needs neither', function (): void {
    $service = Service::factory()->create();
    $team = presentServiceTeam($service);
    $staff = Staff::factory()->create(['user_id' => null, 'email' => 'pic@example.test']);
    app(TeamManagementService::class)->addMember($team, $staff);
    app(StaffAssignmentService::class)->assign($staff, $service->id);
    $validation = app(AssignmentValidationService::class);
    expect($validation->candidates($service, now('Asia/Jakarta')->toDateString())->modelKeys())->toBe([$staff->id]);
    TeamAttendance::query()->where('team_id', $team->id)->update(['status' => 'absent']);
    expect($validation->candidates($service, now('Asia/Jakarta')->toDateString()))->toBeEmpty()
        ->and($validation->candidates($service)->modelKeys())->toBe([$staff->id]);
    $staff->services()->detach($service);
    expect($validation->candidates($service))->toBeEmpty();
});
