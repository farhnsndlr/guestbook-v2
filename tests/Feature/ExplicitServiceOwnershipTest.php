<?php

use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Services\ServiceOwnershipService;
use App\Services\TeamManagementService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
});

test('ownership remains unresolved until explicitly assigned and preserves handlers and membership', function (): void {
    $service = Service::factory()->create();
    $first = Team::factory()->create();
    $second = Team::factory()->create();
    $staff = Staff::factory()->create();
    $management = app(TeamManagementService::class);
    $management->mapService($first, $service);
    $management->mapService($second, $service);
    $management->addMember($first, $staff);
    expect($service->fresh()->owner_team_id)->toBeNull();
    $actor = User::factory()->create();
    $ownership = app(ServiceOwnershipService::class);
    $ownership->assignOwnerTeam($service, $first, $actor);
    $ownership->assignOwnerTeam($service, $second, $actor);
    expect($service->fresh()->owner_team_id)->toBe($second->id)
        ->and($service->activeTeams()->count())->toBe(2)
        ->and($staff->activeTeams()->sole()->id)->toBe($first->id);
});

test('owner must be an active handler', function (): void {
    $service = Service::factory()->create();
    $team = Team::factory()->create();
    $actor = User::factory()->create();
    expect(fn () => app(ServiceOwnershipService::class)->assignOwnerTeam($service, $team, $actor))
        ->toThrow(InvalidArgumentException::class);
    app(TeamManagementService::class)->mapService($team, $service);
    $team->update(['is_active' => false]);
    expect(fn () => app(ServiceOwnershipService::class)->assignOwnerTeam($service, $team, $actor))
        ->toThrow(InvalidArgumentException::class);
    expect($service->fresh()->owner_team_id)->toBeNull();
});

test('owner cannot be removed deactivated or deleted before replacement', function (): void {
    $service = Service::factory()->create();
    $team = Team::factory()->create();
    $management = app(TeamManagementService::class);
    $management->mapService($team, $service);
    app(ServiceOwnershipService::class)->assignOwnerTeam($service, $team, User::factory()->create());
    expect(fn () => $management->deactivateService($team, $service))->toThrow(ValidationException::class);
    expect(fn () => $management->syncServices($team, []))->toThrow(ValidationException::class);
    expect(fn () => $team->update(['is_active' => false]))->toThrow(ValidationException::class);
    expect(fn () => $team->fresh()->delete())->toThrow(ValidationException::class);
    expect($service->fresh()->owner_team_id)->toBe($team->id)
        ->and($service->activeTeams()->count())->toBe(1);
});
