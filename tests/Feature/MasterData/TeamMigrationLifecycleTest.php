<?php

use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamMembership;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

test('stage two migrations up down and constraint verification', function () {
    /** @var Migration $membershipsMigration */
    $membershipsMigration = require database_path('migrations/2026_09_30_071526_create_team_memberships_table.php');
    /** @var Migration $serviceMigration */
    $serviceMigration = require database_path('migrations/2026_09_30_071528_create_team_service_table.php');

    expect(Schema::hasTable('team_memberships'))->toBeTrue()
        ->and(Schema::hasTable('team_service'))->toBeTrue();

    $team = Team::factory()->create();
    $staff = Staff::factory()->create();
    TeamMembership::create([
        'team_id' => $team->id,
        'staff_id' => $staff->id,
        'is_active' => true,
    ]);

    $serviceMigration->down();
    $membershipsMigration->down();

    expect(Schema::hasTable('team_service'))->toBeFalse()
        ->and(Schema::hasTable('team_memberships'))->toBeFalse()
        ->and(Team::whereKey($team->id)->exists())->toBeTrue()
        ->and(Staff::whereKey($staff->id)->exists())->toBeTrue();

    $membershipsMigration->up();
    $serviceMigration->up();

    expect(Schema::hasTable('team_memberships'))->toBeTrue()
        ->and(Schema::hasTable('team_service'))->toBeTrue();
});
