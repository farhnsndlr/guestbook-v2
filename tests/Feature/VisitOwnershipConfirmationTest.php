<?php

use App\Enums\RoleName;
use App\Mail\VisitOwnershipConfirmationMail;
use App\Models\Service;
use App\Models\ServiceHour;
use App\Models\User;
use App\Models\Visitor;
use App\Models\VisitOwnershipConfirmation;
use App\Services\PublicGuestbookService;
use App\Services\RbacService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-10-20 10:00:00', 'Asia/Jakarta'));
    app(RbacService::class)->syncRolesAndPermissions();
    ServiceHour::query()->updateOrCreate(['day_of_week' => now('Asia/Jakarta')->dayOfWeekIso], ['is_active' => true, 'open_time' => '00:00', 'close_time' => '23:59']);
});

afterEach(fn () => $this->travelBack());

function ownershipVisitorAccount(string $email): array
{
    $user = User::factory()->create(['email' => $email, 'email_verified_at' => now()]);
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id, 'email' => $email]);

    return [$user, $visitor];
}

function guestbookData(string $email): array
{
    $service = Service::factory()->create();
    presentServiceTeam($service);

    return ['registration_key' => (string) Str::uuid(), 'nama_lengkap' => 'Nama Sembarangan', 'jenis_kelamin' => 'L', 'alamat' => 'Alamat Sembarangan', 'jenis_identitas' => 'KTP', 'nomor_identitas' => fake()->unique()->numerify('################'), 'telepon' => '08123456789', 'email' => $email, 'instansi' => 'Instansi', 'jabatan' => 'Tamu', 'layanan_id' => $service->id, 'pegawai_id' => null, 'catatan' => null];
}

test('authenticated visit uses session visitor and appears in history in every status', function () {
    Mail::fake();
    [$user, $profile] = ownershipVisitorAccount('owner@example.com');
    $service = app(PublicGuestbookService::class);

    foreach (['Created', 'Verified', 'In Service', 'Completed'] as $status) {
        $visit = $service->registerWalkIn(guestbookData('other@example.com'), user: $user);
        $visit->update(['visit_status' => $status, 'queue_date' => now()->subYear()->toDateString()]);
        expect($visit->visitor_id)->toBe($profile->id);
    }

    $this->actingAs($user)->get(route('history.index'))->assertOk()->assertInertia(fn ($page) => $page->has('history.data', 4));
    Mail::assertNothingSent();
});

test('public email creates anonymous visitor and sends specific confirmation without changing account profile', function () {
    Mail::fake();
    [$user, $profile] = ownershipVisitorAccount('google@example.com');
    $visit = app(PublicGuestbookService::class)->registerWalkIn(guestbookData('google@example.com'));

    expect($visit->visitor_id)->not->toBe($profile->id)
        ->and($profile->fresh()->name)->not->toBe('Nama Sembarangan')
        ->and($visit->visitor->user_id)->toBeNull();
    $this->actingAs($user)->get(route('history.index'))->assertInertia(fn ($page) => $page->has('history.data', 0));
    Mail::assertSent(VisitOwnershipConfirmationMail::class, fn ($mail) => $mail->hasTo('google@example.com') && $mail->visit->is($visit));
});

test('valid confirmation links only specific visit and is idempotent for same account', function () {
    Mail::fake();
    [$user, $profile] = ownershipVisitorAccount('owner@example.com');
    $visit = app(PublicGuestbookService::class)->registerWalkIn(guestbookData('owner@example.com'));
    $confirmation = VisitOwnershipConfirmation::where('visit_id', $visit->id)->firstOrFail();
    $mail = Mail::sent(VisitOwnershipConfirmationMail::class)->first();
    $token = basename(parse_url($mail->confirmationUrl, PHP_URL_PATH));

    $this->get(route('visit-ownership-confirmations.show', $token))->assertOk();
    expect($visit->fresh()->visitor_id)->not->toBe($profile->id);
    $this->actingAs($user)->post(route('visit-ownership-confirmations.store', $token))->assertRedirect(route('history.index'));
    $this->actingAs($user)->post(route('visit-ownership-confirmations.store', $token))->assertRedirect(route('history.index'));
    expect($visit->fresh()->visitor_id)->toBe($profile->id)->and($confirmation->fresh()->confirmed_by)->toBe($user->id);
});

test('expired token and another account are rejected without merge', function () {
    Mail::fake();
    [$owner, $profile] = ownershipVisitorAccount('owner@example.com');
    [$other] = ownershipVisitorAccount('other@example.com');
    $visit = app(PublicGuestbookService::class)->registerWalkIn(guestbookData('owner@example.com'));
    $mail = Mail::sent(VisitOwnershipConfirmationMail::class)->first();
    $token = basename(parse_url($mail->confirmationUrl, PHP_URL_PATH));

    $this->actingAs($other)->post(route('visit-ownership-confirmations.store', $token))->assertForbidden();
    VisitOwnershipConfirmation::where('visit_id', $visit->id)->update(['expires_at' => now()->subMinute()]);
    $this->actingAs($owner)->post(route('visit-ownership-confirmations.store', $token))->assertGone();
    expect($visit->fresh()->visitor_id)->not->toBe($profile->id);
});
