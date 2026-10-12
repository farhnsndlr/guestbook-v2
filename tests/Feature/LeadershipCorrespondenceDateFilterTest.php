<?php

use App\Enums\LeadershipCorrespondenceStatus;
use App\Enums\RoleName;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Carbon\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();

    $this->secretary = User::factory()->create();
    $this->secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $this->service = Service::firstOrCreate(
        ['code' => 'KORESPONDENSI-PIMPINAN'],
        [
            'name' => 'Layanan Korespondensi Pimpinan',
            'is_active' => true,
        ]
    );

    $this->visitor = Visitor::factory()->create();
});

test('index applies date range filters correctly on submitted_at', function () {
    $visit1 = Visit::factory()->for($this->visitor)->for($this->service)->create();
    $c1 = $visit1->leadershipCorrespondence;
    $c1->update(['submitted_at' => Carbon::parse('2026-10-01 10:00:00', 'Asia/Jakarta')->utc()]);

    $visit2 = Visit::factory()->for($this->visitor)->for($this->service)->create();
    $c2 = $visit2->leadershipCorrespondence;
    $c2->update(['submitted_at' => Carbon::parse('2026-10-05 15:00:00', 'Asia/Jakarta')->utc()]);

    $visit3 = Visit::factory()->for($this->visitor)->for($this->service)->create();
    $c3 = $visit3->leadershipCorrespondence;
    $c3->update(['submitted_at' => Carbon::parse('2026-10-10 20:00:00', 'Asia/Jakarta')->utc()]);

    $response = $this->actingAs($this->secretary)->get(route('leadership-correspondences.index', [
        'start_date' => '2026-10-04',
        'end_date' => '2026-10-06',
    ]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('leadership-correspondences/index')
        ->where('filters.start_date', '2026-10-04')
        ->where('filters.end_date', '2026-10-06')
        ->has('correspondences.data', 1)
        ->where('correspondences.data.0.id', $c2->id)
    );
});

test('index preserves date filter alongside search and status', function () {
    $visitorB = Visitor::factory()->create(['name' => 'Budi Sudarsono']);

    $visit1 = Visit::factory()->for($this->visitor)->for($this->service)->create();
    $c1 = $visit1->leadershipCorrespondence;
    $c1->update([
        'submitted_at' => Carbon::parse('2026-10-05 10:00:00', 'Asia/Jakarta')->utc(),
        'status' => LeadershipCorrespondenceStatus::Verified,
    ]);

    $visit2 = Visit::factory()->for($visitorB)->for($this->service)->create();
    $c2 = $visit2->leadershipCorrespondence;
    $c2->update([
        'submitted_at' => Carbon::parse('2026-10-05 11:00:00', 'Asia/Jakarta')->utc(),
        'status' => LeadershipCorrespondenceStatus::Verified,
    ]);

    $response = $this->actingAs($this->secretary)->get(route('leadership-correspondences.index', [
        'start_date' => '2026-10-01',
        'end_date' => '2026-10-10',
        'status' => LeadershipCorrespondenceStatus::Verified->value,
        'search' => 'Budi',
    ]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('leadership-correspondences/index')
        ->where('filters.search', 'Budi')
        ->where('filters.status', LeadershipCorrespondenceStatus::Verified->value)
        ->where('filters.start_date', '2026-10-01')
        ->where('filters.end_date', '2026-10-10')
        ->has('correspondences.data', 1)
        ->where('correspondences.data.0.id', $c2->id)
    );
});

test('index validates reversed date range and returns error in session', function () {
    $response = $this->actingAs($this->secretary)->get(route('leadership-correspondences.index', [
        'start_date' => '2026-10-10',
        'end_date' => '2026-10-05',
    ]));

    $response->assertSessionHasErrors(['end_date']);
});

test('export preserves start_date and end_date filters', function () {
    $visit1 = Visit::factory()->for($this->visitor)->for($this->service)->create();
    $c1 = $visit1->leadershipCorrespondence;
    $c1->update(['submitted_at' => Carbon::parse('2026-10-01 10:00:00', 'Asia/Jakarta')->utc()]);

    $visit2 = Visit::factory()->for($this->visitor)->for($this->service)->create();
    $c2 = $visit2->leadershipCorrespondence;
    $c2->update(['submitted_at' => Carbon::parse('2026-10-05 15:00:00', 'Asia/Jakarta')->utc()]);

    $response = $this->actingAs($this->secretary)->get(route('leadership-correspondences.export', [
        'start_date' => '2026-10-04',
        'end_date' => '2026-10-06',
    ]));

    $response->assertOk();
});
