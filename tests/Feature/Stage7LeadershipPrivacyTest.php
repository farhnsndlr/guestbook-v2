<?php

use App\Enums\LeadershipCorrespondenceStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Mail\LeadershipCorrespondenceStatusMail;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\LeadershipCorrespondence;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\AssignmentLetterService;
use App\Services\HistoryService;
use App\Services\LeadershipCorrespondenceService;
use Database\Seeders\LeadershipServiceSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;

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

test('stage seven model rejects correspondence without exactly one parent', function () {
    expect(fn () => LeadershipCorrespondence::factory()->make(['visit_id' => null, 'appointment_id' => null, 'status' => LeadershipCorrespondenceStatus::Submitted])->save())
        ->toThrow(ValidationException::class);
    expect(fn () => LeadershipCorrespondence::factory()->make(['appointment_id' => Appointment::factory()->create()->id, 'status' => LeadershipCorrespondenceStatus::Submitted])->save())
        ->toThrow(ValidationException::class);
});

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
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create();
    expect($visit->leadershipCorrespondence)->not->toBeNull()
        ->and($appointment->leadershipCorrespondence)->not->toBeNull();

    app(LeadershipCorrespondenceService::class)->verify($appointment->leadershipCorrespondence, $this->secretary);
    expect($appointment->leadershipCorrespondence->fresh()->status)->toBe(LeadershipCorrespondenceStatus::UnderSecretaryReview);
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
    $workflow->recordResponse($correspondence->fresh(), $this->secretary, 'PUBLIC-RESPONSE', 'INTERNAL-STAGE7-SECRET');
    $workflow->complete($correspondence->fresh(), $this->secretary);

    Mail::assertSent(LeadershipCorrespondenceStatusMail::class, 8);
    Mail::assertSent(LeadershipCorrespondenceStatusMail::class, function (LeadershipCorrespondenceStatusMail $mail): bool {
        stage7AssertNoSecrets($mail->render());

        return $mail->hasTo($this->visitor->email);
    });
    expect($this->visitorUser->notifications()->where('type', 'leadership.updated')->count())->toBe(8);
});

test('stage seven rejected status sends safe owner email for appointment and blocks walk-in correspondence rejection', function () {
    Mail::fake();
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create();
    $workflow = app(LeadershipCorrespondenceService::class);
    $workflow->verify($appointment->leadershipCorrespondence, $this->secretary);
    $workflow->reject($appointment->leadershipCorrespondence->fresh(), $this->secretary, 'INTERNAL-STAGE7-SECRET');

    Mail::assertSent(LeadershipCorrespondenceStatusMail::class, function (LeadershipCorrespondenceStatusMail $mail): bool {
        stage7AssertNoSecrets($mail->render());

        return str_contains($mail->body, 'Rejected');
    });

    // Walk-in correspondence rejects administrative reject endpoint without sending email
    $visit = Visit::factory()->for($this->visitor)->for($this->service)->create();
    $this->actingAs($this->secretary)
        ->patch(route('visits.leadership-correspondence.reject', [$visit, $visit->leadershipCorrespondence]), [
            'reason' => 'Ditolak',
        ])
        ->assertForbidden();
    Mail::assertSentTimes(LeadershipCorrespondenceStatusMail::class, 2);
});

test('stage seven visitor appointment exposes only public correspondence fields and walk-in visit hides internal fields', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create();
    $visit = Visit::factory()->for($this->visitor)->for($this->service)->create();

    app(LeadershipCorrespondenceService::class)->verify($appointment->leadershipCorrespondence, $this->secretary);
    app(LeadershipCorrespondenceService::class)->requestRevision($appointment->leadershipCorrespondence->fresh(), $this->secretary, 'INTERNAL-STAGE7-SECRET', 'Catatan aman');

    $apptResponse = $this->actingAs($this->visitorUser)->get(route('appointments.show', $appointment))->assertOk();
    $apptProps = json_encode($apptResponse->viewData('page')['props'], JSON_THROW_ON_ERROR);
    expect($apptProps)->toContain('Catatan aman')->toContain('Needs Revision');
    stage7AssertNoSecrets($apptProps);

    $visitResponse = $this->actingAs($this->visitorUser)->get(route('visits.show', $visit))->assertOk();
    $visitProps = json_encode($visitResponse->viewData('page')['props'], JSON_THROW_ON_ERROR);
    stage7AssertNoSecrets($visitProps);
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
    expect($payload)->toContain('Memerlukan informasi tambahan')->toContain('Pesan aman ekspor');
    stage7AssertNoSecrets($payload);

    Excel::fake();
    $this->actingAs($this->visitorUser)->get(route('history.export'))->assertOk();
    Excel::assertDownloaded('Riwayat_all.xlsx');
});

test('stage seven authorized secretary can download only the correspondence letter', function () {
    Storage::fake('assignment-letters');
    $visit = Visit::factory()->for($this->visitor)->for($this->service)->create();
    $letter = app(AssignmentLetterService::class)->upload($visit, UploadedFile::fake()->create('surat.pdf', 64, 'application/pdf'));

    $this->actingAs($this->secretary)
        ->get(route('leadership-correspondences.letter.download', $visit->leadershipCorrespondence))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertHeader('content-disposition', 'attachment; filename="surat.pdf"');
    Storage::disk('assignment-letters')->assertExists($letter->file_path);

    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    $frontOffice = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE);
    foreach ([$admin, $frontOffice] as $user) {
        $this->actingAs($user)->get(route('leadership-correspondences.letter.download', $visit->leadershipCorrespondence))->assertForbidden();
    }
    $this->actingAs($this->secretary)->get('/leadership-correspondences/'.str()->uuid().'/letter')->assertNotFound();
});

test('stage seven correspondence letter rejects missing file and view permission', function () {
    $visit = Visit::factory()->for($this->visitor)->for($this->service)->create();
    $role = Role::findByName(RoleName::LEADERSHIP_SECRETARY->value);
    $role->revokePermissionTo(PermissionName::LeadershipCorrespondenceView->value);
    $this->secretary->unsetRelation('roles');
    $this->actingAs($this->secretary)->get(route('leadership-correspondences.letter.download', $visit->leadershipCorrespondence))->assertForbidden();

    $role->givePermissionTo(PermissionName::LeadershipCorrespondenceView->value);
    $this->secretary->unsetRelation('roles');
    $this->actingAs($this->secretary)->get(route('leadership-correspondences.letter.download', $visit->leadershipCorrespondence))
        ->assertRedirect()
        ->assertSessionHas('error', 'Surat tugas tidak ditemukan.');
});

test('stage seven history exposes public correspondence only to the owning visitor', function () {
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create();
    $service = app(LeadershipCorrespondenceService::class);
    $service->verify($appointment->leadershipCorrespondence, $this->secretary);
    $service->verify($appointment->leadershipCorrespondence->fresh(), $this->secretary);
    $service->approve($appointment->leadershipCorrespondence->fresh(), $this->secretary);
    $service->forwardToLeadership($appointment->leadershipCorrespondence->fresh(), $this->secretary);
    $service->recordResponse(
        $appointment->leadershipCorrespondence->fresh(),
        $this->secretary,
        'PUBLIC-NOTE-RESPONSE',
        'INTERNAL-SECRET-RESPONSE',
    );

    $this->actingAs($this->visitorUser)->get(route('history.index'))->assertInertia(fn ($page) => $page
        ->where('history.data.0.correspondence_status', 'Sedang diproses')
        ->where('history.data.0.correspondence_response', 'PUBLIC-NOTE-RESPONSE'));

    $this->actingAs($this->visitorUser)->get(route('appointments.show', $appointment))->assertInertia(fn ($page) => $page
        ->where('appointment.leadership_correspondence.public_response', 'PUBLIC-NOTE-RESPONSE')
        ->missing('appointment.leadership_correspondence.internal_response')
        ->missing('appointment.leadership_correspondence.response'));

    $actors = [
        User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::ADMINISTRATOR),
        User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::FRONT_OFFICE),
    ];
    foreach ($actors as $actor) {
        $this->actingAs($actor)->get(route('history.index'))->assertInertia(fn ($page) => $page
            ->missing('history.data.0.correspondence_status')
            ->missing('history.data.0.correspondence_notes')
            ->missing('history.data.0.correspondence_response'));
    }
});

test('stage seven history omits correspondence fields for assigned staff', function () {
    $staffUser = User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::STAFF);
    $staff = Staff::factory()->create(['user_id' => $staffUser->id]);
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create(['staff_id' => $staff->id]);
    app(LeadershipCorrespondenceService::class)->verify($appointment->leadershipCorrespondence, $this->secretary);
    app(LeadershipCorrespondenceService::class)->requestRevision($appointment->leadershipCorrespondence->fresh(), $this->secretary, 'INTERNAL-STAGE7-SECRET', 'Lengkapi lampiran');

    $this->actingAs($staffUser)->get(route('history.index'))->assertInertia(fn ($page) => $page
        ->missing('history.data.0.correspondence_status')
        ->missing('history.data.0.correspondence_notes')
        ->missing('history.data.0.correspondence_response'));
});

test('stage seven secretary with correspondence permissions may read and export', function () {
    Excel::fake();
    $correspondence = Visit::factory()->for($this->visitor)->for($this->service)->create()->leadershipCorrespondence;

    $this->actingAs($this->secretary)->get(route('leadership-correspondences.index'))->assertOk();
    $this->actingAs($this->secretary)->get(route('leadership-correspondences.show', $correspondence))->assertOk();
    $this->actingAs($this->secretary)->get(route('leadership-correspondences.export'))->assertOk();
    Excel::assertDownloaded('Leadership_Correspondence.xlsx');
});

test('stage seven secretary without view or export permission is denied', function () {
    $correspondence = Visit::factory()->for($this->visitor)->for($this->service)->create()->leadershipCorrespondence;
    $role = Role::findByName(RoleName::LEADERSHIP_SECRETARY->value);
    $role->revokePermissionTo(PermissionName::LeadershipCorrespondenceView->value);
    $this->secretary->unsetRelation('roles');

    $this->actingAs($this->secretary)->get(route('leadership-correspondences.index'))->assertForbidden();
    $this->actingAs($this->secretary)->get(route('leadership-correspondences.show', $correspondence))->assertForbidden();

    $role->givePermissionTo(PermissionName::LeadershipCorrespondenceView->value);
    $role->revokePermissionTo(PermissionName::LeadershipCorrespondenceExport->value);
    $this->secretary->unsetRelation('roles');
    $this->actingAs($this->secretary)->get(route('leadership-correspondences.export'))->assertForbidden();
});

test('stage seven internal meeting pages do not expose private correspondence to administrative roles', function () {
    $actors = [
        User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::ADMINISTRATOR),
        User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::FRONT_OFFICE),
    ];
    $visit = Visit::factory()->for($this->visitor)->for($this->service)->create();
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create();

    foreach ($actors as $actor) {
        foreach ([route('visits.show', $visit) => 'visit', route('appointments.show', $appointment) => 'appointment'] as $url => $prop) {
            $this->actingAs($actor)->get($url)->assertInertia(fn ($page) => $page->missing("{$prop}.leadership_correspondence"));
        }
    }
});

test('stage seven model leaves invalid parent IDs to foreign key enforcement', function () {
    expect(fn () => LeadershipCorrespondence::factory()->make([
        'visit_id' => (string) str()->uuid(),
        'appointment_id' => null,
        'status' => LeadershipCorrespondenceStatus::Submitted,
    ])->save())->toThrow(QueryException::class);
});

test('stage seven direct secretary endpoints enforce private read access and validated transition contract', function () {
    $visitCorrespondence = Visit::factory()->for($this->visitor)->for($this->service)->create()->leadershipCorrespondence;
    $appointment = Appointment::factory()->for($this->visitor)->for($this->service)->create();
    $appointmentCorrespondence = $appointment->leadershipCorrespondence;
    $admin = User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::ADMINISTRATOR);
    $frontOffice = User::factory()->create(['email_verified_at' => now()])->assignRole(RoleName::FRONT_OFFICE);

    foreach ([$admin, $frontOffice] as $user) {
        $this->actingAs($user)->get(route('leadership-correspondences.index'))->assertForbidden();
        $this->actingAs($user)->get(route('leadership-correspondences.show', $visitCorrespondence))->assertForbidden();
        $this->actingAs($user)->get(route('leadership-correspondences.export'))->assertForbidden();
    }

    $this->actingAs($admin)->patch(route('visits.leadership-correspondence.verify', [$visitCorrespondence->visit, $visitCorrespondence]))->assertForbidden();
    // Walk-in administrative endpoints return 403 Forbidden even for SEKPRI
    $this->actingAs($this->secretary)->patch(route('visits.leadership-correspondence.verify', [$visitCorrespondence->visit, $visitCorrespondence]))->assertForbidden();
    $this->actingAs($this->secretary)->patch(route('visits.leadership-correspondence.reject', [$visitCorrespondence->visit, $visitCorrespondence]), ['reason' => 'Alasan'])->assertForbidden();

    // Appointment correspondence validates transition contract for SEKPRI
    $this->actingAs($this->secretary)->patch(route('appointments.leadership-correspondence.reject', [$appointment, $appointmentCorrespondence]))
        ->assertSessionHasErrors('reason');
    $this->actingAs($this->secretary)->patch(route('appointments.leadership-correspondence.verify', [$appointment, $appointmentCorrespondence]))
        ->assertRedirect();
});
