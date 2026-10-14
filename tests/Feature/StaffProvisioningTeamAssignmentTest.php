<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Support\Str;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

test('oauth user promoted to staff requires team assignment and appears in assignment after team is mapped', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    // 1. Google OAuth user created as Registered Visitor
    $oauthUser = User::factory()->create([
        'name' => 'Budi Santoso',
        'email' => 'budi.santoso@example.com',
    ]);
    $oauthUser->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $oauthUser->id]);

    // Admin promotes user: Registered Visitor -> Staff
    $response = $this->actingAs($admin)->post(route('users.role', $oauthUser), [
        'role' => RoleName::STAFF->value,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('requires_team_assignment', true);
    $response->assertSessionHas('provisioned_staff_name', 'Budi Santoso');

    // 2. Staff profile created
    $staff = Staff::where('user_id', $oauthUser->id)->first();
    expect($staff)->not->toBeNull()
        ->and($staff->email)->toBe('budi.santoso@example.com')
        ->and($staff->name)->toBe('Budi Santoso');

    // 3. Team is not yet present
    expect($staff->activeTeams()->count())->toBe(0);

    // 4. Admin assigns team via staff.teams.assign endpoint
    $team = Team::factory()->create(['is_active' => true, 'code' => 'KARIER']);
    $service = Service::factory()->create(['is_active' => true]);
    $team->services()->attach($service->id, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $assignResponse = $this->actingAs($admin)->post(route('staff.teams.assign', $staff), [
        'team_ids' => [$team->id],
    ]);

    $assignResponse->assertRedirect();
    $assignResponse->assertSessionHasNoErrors();

    // 5. Membership created
    $staff->refresh();
    expect($staff->activeTeams()->pluck('teams.id')->all())->toContain($team->id);

    // 6. Staff appears in meeting assignment options
    $appointment = Appointment::factory()->create([
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    $optionsResponse = $this->actingAs($admin)->getJson(route('appointments.assignment-options', $appointment));
    $optionsResponse->assertOk();

    $teamsData = $optionsResponse->json('teams');
    $assignedTeam = collect($teamsData)->firstWhere('id', $team->id);
    expect($assignedTeam)->not->toBeNull();

    $staffList = collect($assignedTeam['staff']);
    expect($staffList->pluck('id')->all())->toContain($staff->id);
});
