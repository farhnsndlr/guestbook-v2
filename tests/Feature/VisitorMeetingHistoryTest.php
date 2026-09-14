<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\HistoryClaim;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use App\Services\VisitorHistoryLinkService;

beforeEach(fn () => app(RbacService::class)->syncRolesAndPermissions());

function visitorAccount(bool $verified = true): array
{
    $user = User::factory()->when(! $verified, fn ($factory) => $factory->unverified())->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR);
    $visitor = Visitor::factory()->create(['user_id' => $user->id, 'email' => $user->email]);

    return [$user, $visitor];
}

test('public walk in email cannot overwrite or link account visitor', function () {
    [$owner, $ownedVisitor] = visitorAccount();
    $before = $ownedVisitor->only(['name', 'phone', 'identification_number']);

    $publicVisitor = Visitor::factory()->create([
        'user_id' => null,
        'email' => $owner->email,
        'identification_number' => fake()->unique()->numerify('################'),
    ]);

    expect($publicVisitor->user_id)->toBeNull()
        ->and($ownedVisitor->fresh()->only(['name', 'phone', 'identification_number']))->toBe($before);
});

test('registration does not claim an existing visitor by email', function () {
    $existing = Visitor::factory()->create(['user_id' => null, 'email' => 'same@example.test']);

    $this->post('/register', [
        'name' => 'New Account', 'email' => 'same@example.test', 'phone' => '081200000000',
        'password' => 'Password123!', 'password_confirmation' => 'Password123!',
    ])->assertRedirect();

    $user = User::where('email', 'same@example.test')->firstOrFail();
    expect($existing->fresh()->user_id)->toBeNull()
        ->and($user->visitor)->not->toBeNull()
        ->and($user->visitor->id)->not->toBe($existing->id);
});

test('unverified account cannot submit claim and verification alone does not expose old history', function () {
    [$user] = visitorAccount(false);
    $legacy = Visitor::factory()->create(['email' => $user->email, 'user_id' => null]);
    Visit::factory()->create(['visitor_id' => $legacy->id]);
    $service = Service::factory()->create();

    $this->actingAs($user)->post(route('history-claims.store'), [
        'visit_date' => today()->toDateString(), 'service_id' => $service->id,
    ])->assertRedirect(route('verification.notice'));

    $user->markEmailAsVerified();
    $this->actingAs($user)->get(route('history.index'))->assertDontSee($legacy->name);
});

test('approved claim links exact visitor idempotently and conflict cannot be stolen', function () {
    [$user, $emptyProfile] = visitorAccount();
    $emptyProfile->delete();
    $legacy = Visitor::factory()->create(['user_id' => null]);
    $visit = Visit::factory()->create(['visitor_id' => $legacy->id]);
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $claim = HistoryClaim::factory()->create(['user_id' => $user->id, 'service_id' => $visit->service_id]);
    $service = app(VisitorHistoryLinkService::class);

    $service->approve($claim, $admin, $visit, 'Identitas dan bukti kunjungan cocok.');
    $service->approve($claim, $admin, $visit, 'Pengulangan aman.');

    expect($legacy->fresh()->user_id)->toBe($user->id)
        ->and($claim->fresh()->status)->toBe('Approved');

    [$otherUser] = visitorAccount();
    $otherClaim = HistoryClaim::factory()->create(['user_id' => $otherUser->id, 'service_id' => $visit->service_id]);
    expect(fn () => $service->approve($otherClaim, $admin, $visit, 'Tidak sah.'))->toThrow(InvalidArgumentException::class);
});

test('rejected claim grants no access', function () {
    [$user] = visitorAccount();
    $legacy = Visitor::factory()->create(['user_id' => null]);
    $visit = Visit::factory()->create(['visitor_id' => $legacy->id]);
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $claim = HistoryClaim::factory()->create(['user_id' => $user->id, 'service_id' => $visit->service_id]);

    app(VisitorHistoryLinkService::class)->reject($claim, $admin, 'Bukti tidak cukup.');

    $this->actingAs($user)->get(route('visits.show', $visit))->assertForbidden();
    expect($legacy->fresh()->user_id)->toBeNull();
});

test('visitor history combines records and removes appointment duplicated by visit', function () {
    [$user, $visitor] = visitorAccount();
    $appointment = Appointment::factory()->create(['visitor_id' => $visitor->id]);
    Visit::factory()->create(['visitor_id' => $visitor->id, 'appointment_id' => $appointment->id]);
    Visit::factory()->create(['visitor_id' => $visitor->id, 'appointment_id' => null]);
    Appointment::factory()->create(['visitor_id' => $visitor->id]);

    $this->actingAs($user)->get(route('history.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('history.total', 3)->where('layout_variant', 'visitor'));
});

test('changing account email does not move stable visitor ownership', function () {
    [$user, $visitor] = visitorAccount();
    $visit = Visit::factory()->create(['visitor_id' => $visitor->id]);
    $user->update(['email' => 'changed@example.test']);

    expect($visit->fresh()->visitor_id)->toBe($visitor->id)
        ->and($visitor->fresh()->user_id)->toBe($user->id);
});
