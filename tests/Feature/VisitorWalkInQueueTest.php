<?php

use App\Enums\RoleName;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

function visitorQueueOwner(): array
{
    $user = User::factory()->create()->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);

    return [$user, $visitor];
}

function eligibleVisitorWalkIn(Visitor $visitor): Visit
{
    return Visit::factory()->walkIn()->create([
        'visitor_id' => $visitor->id,
        'visit_status' => 'Verified',
        'queue_date' => null,
        'queue_type' => null,
        'queue_number' => null,
    ]);
}

test('visitor enqueues own verified walk-in with one action and sees persisted queue state', function () {
    [$user, $visitor] = visitorQueueOwner();
    $visit = eligibleVisitorWalkIn($visitor);

    $this->actingAs($user)->post(route('visits.enqueue', $visit))->assertRedirect()->assertSessionHas('success');

    $visit->refresh();
    expect($visit->visit_status)->toBe('Waiting')
        ->and($visit->queue_type)->toBe('walk_in')
        ->and($visit->queue_number)->toBe(1)
        ->and($visit->arrived_at)->not->toBeNull()
        ->and($visit->logs()->where('new_status', 'Checked-in')->exists())->toBeTrue()
        ->and($visit->logs()->where('new_status', 'Waiting')->exists())->toBeTrue();

    $this->get(route('visits.show', $visit))->assertInertia(fn (Assert $page) => $page
        ->component('visits/show')
        ->where('layout_variant', 'visitor')
        ->where('transitions.can_enqueue', false)
        ->where('visit.queue_type', 'walk_in')
        ->where('visit.queue_number', 1));
});

test('repeated enqueue is idempotent and does not allocate another number', function () {
    [$user, $visitor] = visitorQueueOwner();
    $visit = eligibleVisitorWalkIn($visitor);

    $this->actingAs($user)->post(route('visits.enqueue', $visit))->assertSessionHas('success');
    $this->post(route('visits.enqueue', $visit))->assertSessionHas('success');

    expect($visit->fresh()->queue_number)->toBe(1)
        ->and(Visit::whereNotNull('queue_number')->count())->toBe(1)
        ->and(DB::table('visit_queue_counters')->where('queue_type', 'walk_in')->value('last_number'))->toBe(1);
});

test('visitor cannot enqueue another visitor walk-in', function () {
    [$owner, $visitor] = visitorQueueOwner();
    [$other] = visitorQueueOwner();
    $visit = eligibleVisitorWalkIn($visitor);

    $this->actingAs($other)->post(route('visits.enqueue', $visit))->assertForbidden();
    $this->get(route('visits.show', $visit))->assertForbidden();

    expect($visit->fresh()->queue_number)->toBeNull();
});

test('terminal and appointment visits cannot enter walk-in queue', function (string $status, string $source) {
    [$user, $visitor] = visitorQueueOwner();
    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'visit_source' => $source,
        'visit_status' => $status,
        'queue_date' => null,
        'queue_type' => null,
        'queue_number' => null,
    ]);

    $this->actingAs($user)->post(route('visits.enqueue', $visit))->assertSessionHas('error');

    expect($visit->fresh()->queue_number)->toBeNull();
})->with([
    ['Completed', 'Walk-in'],
    ['Cancelled', 'Walk-in'],
    ['Verified', 'Appointment'],
]);
