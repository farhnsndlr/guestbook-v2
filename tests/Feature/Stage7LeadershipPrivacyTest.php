<?php

use App\Enums\LeadershipCorrespondenceStatus;
use App\Enums\RoleName;
use App\Mail\LeadershipCorrespondenceStatusMail;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\HistoryService;
use App\Services\LeadershipCorrespondenceService;
use Database\Seeders\LeadershipServiceSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class, RolePermissionSeeder::class, LeadershipServiceSeeder::class]);
    $this->service = Service::where('code', 'KORESPONDENSI-PIMPINAN')->sole();
    $this->secretary = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY);
    $this->visitorUser = User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::REGISTERED_VISITOR);
    $this->visitor = Visitor::factory()->create(['user_id' => $this->visitorUser->id, 'email' => $this->visitorUser->email]);
});

function stage7AssertNoSecrets(string $payload): void
{
    expect($payload)->not->toContain('INTERNAL-STAGE7-SECRET')
        ->not->toContain('Secretary Stage7 Actor')
        ->not->toContain('STAGE7-TEAM-SECRET')
        ->not->toContain('Stage7 Secret Staff');
}

test('stage seven secretary receives submitted notification with safe payload', function () {
    $visit = Visit::factory()->for($this->visitor)->for($this->service)->create();
    $notification = DatabaseNotification::query()->where('notifiable_id', $this->secretary->id)->sole();

    expect($notification->type)->toBe('leadership.submitted')
        ->and($notification->data)->toHaveKeys(['title', 'message', 'url'])
        ->and(json_encode($notification->data, JSON_THROW_ON_ERROR))->not->toContain($this->visitor->email)
        ->not->toContain($this->visitor->identification_number)
        ->and($notification->data['url'])->toBe(route('leadership-correspondences.show', $visit->leadershipCorrespondence));
});

test('stage seven owner notification happens after committed transition and exposes no actor or internal notes', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create();
    $correspondence = $appointment->leadershipCorrespondence;
    $this->secretary->update(['name' => 'Secretary Stage7 Actor']);

    app(LeadershipCorrespondenceService::class)->verify($correspondence, $this->secretary);

    $notification = DatabaseNotification::query()->where('notifiable_id', $this->visitorUser->id)->sole();
    expect($notification->type)->toBe('leadership.updated')
        ->and($notification->data['url'])->toBe(route('history.index'));
    stage7AssertNoSecrets(json_encode($notification->data, JSON_THROW_ON_ERROR));
    expect($correspondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::UnderSecretaryReview);
});

test('stage seven notification transport failure never rolls back creation or transition', function () {
    Notification::partialMock()->shouldReceive('send')->andThrow(new RuntimeException('mail transport failed'));
    $visit = Visit::factory()->for($this->visitor)->for($this->service)->create();
    expect($visit->leadershipCorrespondence)->not->toBeNull();

    app(LeadershipCorrespondenceService::class)->verify($visit->leadershipCorrespondence, $this->secretary);
    expect($visit->leadershipCorrespondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::UnderSecretaryReview);
});

test('stage seven required owner statuses send safe email and database notification', function () {
    Mail::fake();
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create();
    $correspondence = $appointment->leadershipCorrespondence;
    $workflow = app(LeadershipCorrespondenceService::class);

    $workflow->verify($correspondence, $this->secretary);
    $workflow->requestRevision($correspondence->fresh(), $this->secretary, 'INTERNAL-STAGE7-SECRET', 'Perbaiki dokumen');
    $workflow->verify($correspondence->fresh(), $this->secretary);
    $workflow->verify($correspondence->fresh(), $this->secretary);
    $workflow->approve($correspondence->fresh(), $this->secretary);
    $workflow->forwardToLeadership($correspondence->fresh(), $this->secretary);
    $workflow->recordResponse($correspondence->fresh(), $this->secretary, 'INTERNAL-STAGE7-SECRET');
    $workflow->complete($correspondence->fresh(), $this->secretary);

    Mail::assertSent(LeadershipCorrespondenceStatusMail::class, 8);
    Mail::assertSent(LeadershipCorrespondenceStatusMail::class, function (LeadershipCorrespondenceStatusMail $mail): bool {
        stage7AssertNoSecrets($mail->render());

        return $mail->hasTo($this->visitor->email);
    });
    expect($this->visitorUser->notifications()->where('type', 'leadership.updated')->count())->toBe(8);
});

test('stage seven rejected status sends safe owner email', function () {
    Mail::fake();
    $visit = Visit::factory()->for($this->visitor)->for($this->service)->create();
    $workflow = app(LeadershipCorrespondenceService::class);
    $workflow->verify($visit->leadershipCorrespondence, $this->secretary);
    $workflow->reject($visit->leadershipCorrespondence->fresh(), $this->secretary, 'INTERNAL-STAGE7-SECRET');

    Mail::assertSent(LeadershipCorrespondenceStatusMail::class, function (LeadershipCorrespondenceStatusMail $mail): bool {
        stage7AssertNoSecrets($mail->render());

        return str_contains($mail->body, 'Rejected');
    });
});

test('stage seven visitor appointment and visit show expose only public correspondence fields', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create();
    $visit = Visit::factory()->for($this->visitor)->for($this->service)->create();
    foreach ([$appointment->leadershipCorrespondence, $visit->leadershipCorrespondence] as $correspondence) {
        app(LeadershipCorrespondenceService::class)->verify($correspondence, $this->secretary);
        app(LeadershipCorrespondenceService::class)->requestRevision($correspondence->fresh(), $this->secretary, 'INTERNAL-STAGE7-SECRET', 'Catatan aman');
    }

    foreach ([route('appointments.show', $appointment), route('visits.show', $visit)] as $url) {
        $response = $this->actingAs($this->visitorUser)->get($url)->assertOk();
        $props = json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR);
        expect($props)->toContain('Catatan aman')->toContain('Needs Revision');
        stage7AssertNoSecrets($props);
    }
});

test('stage seven visitor surfaces hide actor team staff and internal secret fixture', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create();
    $visit = Visit::factory()->for($this->visitor)->for($this->service)->create();
    $feedback = Feedback::factory()->create(['appointment_id' => $appointment->id, 'visit_id' => null, 'comment' => 'Umpan balik aman']);
    app(LeadershipCorrespondenceService::class)->verify($appointment->leadershipCorrespondence, $this->secretary);
    app(LeadershipCorrespondenceService::class)->requestRevision($appointment->leadershipCorrespondence->fresh(), $this->secretary, 'INTERNAL-STAGE7-SECRET', 'Pesan aman');

    $urls = [
        route('guestbook.create'), route('appointments.visitor.create'), route('dashboard'), route('history.index'),
        route('appointments.show', $appointment), route('visits.show', $visit), route('visitor.feedback.index'),
        route('visitor.feedback.show', $feedback),
    ];
    foreach ($urls as $url) {
        $response = $this->actingAs($this->visitorUser)->get($url)->assertOk();
        stage7AssertNoSecrets($response->getContent());
    }

    $notificationPayload = json_encode($this->visitorUser->notifications()->get()->pluck('data'), JSON_THROW_ON_ERROR);
    stage7AssertNoSecrets($notificationPayload);
});

test('stage seven visitor history export contains public status message and no internal fields', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create();
    app(LeadershipCorrespondenceService::class)->verify($appointment->leadershipCorrespondence, $this->secretary);
    app(LeadershipCorrespondenceService::class)->requestRevision($appointment->leadershipCorrespondence->fresh(), $this->secretary, 'INTERNAL-STAGE7-SECRET', 'Pesan aman ekspor');

    $rows = app(HistoryService::class)->exportRows($this->visitorUser, []);
    $payload = json_encode($rows, JSON_THROW_ON_ERROR);
    expect($payload)->toContain('Needs Revision')->toContain('Pesan aman ekspor');
    stage7AssertNoSecrets($payload);

    Excel::fake();
    $this->actingAs($this->visitorUser)->get(route('history.export'))->assertOk();
    Excel::assertDownloaded('Riwayat_all.xlsx');
});

test('stage seven direct secretary endpoints enforce role and validated transition contract', function () {
    $correspondence = Visit::factory()->for($this->visitor)->for($this->service)->create()->leadershipCorrespondence;
    $admin = User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::ADMINISTRATOR);

    $this->actingAs($admin)->get(route('leadership-correspondences.index'))->assertOk();
    $this->actingAs($admin)->patch(route('visits.leadership-correspondence.verify', [$correspondence->visit, $correspondence]))->assertForbidden();
    $this->actingAs($this->secretary)->patch(route('visits.leadership-correspondence.reject', [$correspondence->visit, $correspondence]))
        ->assertSessionHasErrors('reason');
    $this->actingAs($this->secretary)->patch(route('visits.leadership-correspondence.verify', [$correspondence->visit, $correspondence]))
        ->assertRedirect();
});
