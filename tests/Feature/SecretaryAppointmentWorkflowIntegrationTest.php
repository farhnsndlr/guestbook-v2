<?php

use App\Enums\LeadershipCorrespondenceStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Models\Appointment;
use App\Models\AssignmentLetter;
use App\Models\LeadershipCorrespondence;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AppointmentWorkflowService;
use App\Services\RbacService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();

    $this->secretary = User::factory()->create();
    $this->secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $this->service = Service::firstOrCreate(
        ['code' => 'KORESPONDENSI-PIMPINAN'],
        [
            'name' => 'Layanan Korespondensi Pimpinan',
            'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            'is_active' => true,
        ]
    );

    $this->team = Team::firstOrCreate(
        ['code' => 'SEKPRI'],
        [
            'name' => 'Sekretariat Pimpinan',
            'is_active' => true,
        ]
    );
    $this->staff = Staff::factory()->create([
        'user_id' => $this->secretary->id,
        'is_active' => true,
    ]);
    TeamMembership::factory()->create([
        'team_id' => $this->team->id,
        'staff_id' => $this->staff->id,
        'is_active' => true,
        'is_leader' => false,
    ]);
    $this->service->forceFill(['owner_team_id' => $this->team->id])->save();
    $this->team->services()->syncWithoutDetaching([$this->service->id => ['id' => (string) Str::uuid(), 'is_active' => true]]);
    $this->service->staff()->syncWithoutDetaching([$this->staff->id]);

    $this->visitor = Visitor::factory()->create();
});

test('secretary can view leadership appointment without 403', function () {
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->team->id,
        'staff_id' => $this->staff->id,
        'visitor_id' => $this->visitor->id,
        'status' => 'Pending',
    ]);

    $response = $this->actingAs($this->secretary)->get(route('appointments.show', $appointment));
    $response->assertOk();
});

test('secretary cannot view ordinary non-leadership appointment', function () {
    $regularService = Service::factory()->create([
        'workflow_type' => ServiceWorkflowType::General,
        'code' => 'REGULAR-SERVICE',
    ]);

    $appointment = Appointment::factory()->create([
        'service_id' => $regularService->id,
        'team_id' => $this->team->id,
        'staff_id' => $this->staff->id,
        'visitor_id' => $this->visitor->id,
        'status' => 'Pending',
    ]);

    $response = $this->actingAs($this->secretary)->get(route('appointments.show', $appointment));
    $response->assertForbidden();
});

test('secretary can preview and download assignment letter via correspondence route', function () {
    Storage::fake('assignment-letters');

    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->team->id,
        'staff_id' => $this->staff->id,
        'visitor_id' => $this->visitor->id,
        'status' => 'Approved',
    ]);

    $correspondence = LeadershipCorrespondence::where('appointment_id', $appointment->id)->firstOrFail();

    $file = UploadedFile::fake()->create('surat-tugas.pdf', 500, 'application/pdf');
    $path = $file->store('letters', 'assignment-letters');

    AssignmentLetter::create([
        'assignable_type' => Appointment::class,
        'assignable_id' => $appointment->id,
        'file_path' => $path,
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 500 * 1024,

    ]);

    // Test preview letter
    $previewResponse = $this->actingAs($this->secretary)
        ->get(route('leadership-correspondences.letter.preview', $correspondence));
    $previewResponse->assertOk();
    expect($previewResponse->headers->get('content-disposition'))->toContain('inline; filename="surat-tugas.pdf"');

    // Test download letter
    $downloadResponse = $this->actingAs($this->secretary)
        ->get(route('leadership-correspondences.letter.download', $correspondence));
    $downloadResponse->assertOk();
    expect($downloadResponse->headers->get('content-disposition'))->toContain('attachment; filename="surat-tugas.pdf"');
});

test('secretary can start, complete appointment and record service result with idempotent feedback', function () {
    Mail::fake();

    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->team->id,
        'staff_id' => $this->staff->id,
        'visitor_id' => $this->visitor->id,
        'assigned_at' => now(),
        'assigned_by' => $this->secretary->id,
        'status' => 'Approved',
        'scheduled_at' => now()->addHour(),
    ]);

    $correspondence = LeadershipCorrespondence::where('appointment_id', $appointment->id)->firstOrFail();
    $correspondence->update(['status' => LeadershipCorrespondenceStatus::Approved]);

    // 1. Verify show page props include appointment capabilities
    $showResponse = $this->actingAs($this->secretary)->get(route('leadership-correspondences.show', $correspondence));
    $showResponse->assertOk();
    $showResponse->assertInertia(fn (Assert $page) => $page
        ->component('leadership-correspondences/show')
        ->where('appointment_capabilities.can_start', true)
        ->where('appointment_capabilities.can_complete', false)
        ->where('appointment_capabilities.can_record_result', false)
    );

    // 2. Secretary starts the appointment
    $startResponse = $this->actingAs($this->secretary)->post(route('appointments.start', $appointment));
    $startResponse->assertRedirect();
    expect($appointment->fresh()->status)->toBe('In Progress')
        ->and($appointment->fresh()->started_at)->not->toBeNull();

    // 3. Verify show page props now allows completing
    $showResponse2 = $this->actingAs($this->secretary)->get(route('leadership-correspondences.show', $correspondence));
    $showResponse2->assertOk();
    $showResponse2->assertInertia(fn (Assert $page) => $page
        ->component('leadership-correspondences/show')
        ->where('appointment_capabilities.can_start', false)
        ->where('appointment_capabilities.can_complete', true)
        ->where('appointment_capabilities.can_record_result', false)
    );

    // 4. Secretary completes the appointment
    $completeResponse = $this->actingAs($this->secretary)->post(route('appointments.complete', $appointment));
    $completeResponse->assertRedirect();
    $freshAppointment = $appointment->fresh();
    expect($freshAppointment->status)->toBe('Completed')
        ->and($freshAppointment->completed_at)->not->toBeNull()
        ->and($freshAppointment->feedback_token)->not->toBeNull()
        ->and($freshAppointment->feedback_email_sent_at)->not->toBeNull();

    // Verify feedback email sent once
    Mail::assertSentCount(1);

    // Calling workflowService->sendFeedbackEmail again is idempotent (no duplicate email)
    app(AppointmentWorkflowService::class)->sendFeedbackEmail($freshAppointment);
    Mail::assertSentCount(1);

    // 5. Secretary records service result
    $resultResponse = $this->actingAs($this->secretary)->put(route('appointments.service-result.update', $appointment), [
        'meeting_result' => 'Hasil pertemuan dengan Pimpinan mengenai kerjasama strategis.',
        'follow_up' => 'Penandatanganan dokumen perjanjian.',
        'follow_up_status' => 'Perlu Tindak Lanjut',
    ]);
    $resultResponse->assertRedirect();

    $updatedAppt = $appointment->fresh();
    expect($updatedAppt->meeting_result)->toBe('Hasil pertemuan dengan Pimpinan mengenai kerjasama strategis.')
        ->and($updatedAppt->follow_up)->toBe('Penandatanganan dokumen perjanjian.')
        ->and($updatedAppt->follow_up_status)->toBe('Perlu Tindak Lanjut')
        ->and($updatedAppt->result_recorded_by)->toBe($this->secretary->id);
});

test('operational staff and visitor cannot start or complete leadership appointment', function () {
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->team->id,
        'staff_id' => $this->staff->id,
        'visitor_id' => $this->visitor->id,
        'status' => 'Approved',
    ]);

    $visitorUser = User::factory()->create();
    $visitorUser->assignRole(RoleName::REGISTERED_VISITOR->value);

    $this->actingAs($visitorUser)->post(route('appointments.start', $appointment))->assertForbidden();
    $this->actingAs($visitorUser)->post(route('appointments.complete', $appointment))->assertForbidden();

    // Staff not assigned to this appointment
    $otherStaffUser = User::factory()->create();
    $otherStaffUser->assignRole(RoleName::STAFF->value);

    $this->actingAs($otherStaffUser)->post(route('appointments.start', $appointment))->assertForbidden();
    $this->actingAs($otherStaffUser)->post(route('appointments.complete', $appointment))->assertForbidden();
});

test('secretary cannot access correspondence letter with arbitrary mismatched id', function () {
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->team->id,
        'staff_id' => $this->staff->id,
        'visitor_id' => $this->visitor->id,
        'status' => 'Approved',
    ]);

    $randomId = (string) Str::uuid();
    $this->actingAs($this->secretary)
        ->get("/leadership-correspondences/{$randomId}/letter/preview")
        ->assertNotFound();
});

test('secretary with only view permission cannot start complete or record result', function () {
    $restrictedSecretary = User::factory()->create();
    $restrictedRole = Role::create(['name' => 'RestrictedSecretary', 'guard_name' => 'web']);
    $restrictedRole->givePermissionTo(PermissionName::LeadershipCorrespondenceView->value);
    // Assign role with name LEADERSHIP_SECRETARY
    $restrictedSecretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    Role::findByName(RoleName::LEADERSHIP_SECRETARY->value)->revokePermissionTo(PermissionName::LeadershipCorrespondenceComplete->value);
    $restrictedSecretary->unsetRelation('roles');
    $restrictedSecretary->unsetRelation('permissions');

    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->team->id,
        'staff_id' => $this->staff->id,
        'visitor_id' => $this->visitor->id,
        'assigned_at' => now(),
        'assigned_by' => $this->secretary->id,
        'status' => 'Approved',
    ]);

    $this->actingAs($restrictedSecretary)->post(route('appointments.start', $appointment))->assertForbidden();

    $appointment->update(['status' => 'In Progress', 'started_at' => now()]);
    $this->actingAs($restrictedSecretary)->post(route('appointments.complete', $appointment))->assertForbidden();

    $appointment->update(['status' => 'Completed', 'completed_at' => now()]);
    $this->actingAs($restrictedSecretary)->put(route('appointments.service-result.update', $appointment), [
        'meeting_result' => 'Test result',
        'follow_up_status' => 'Tidak Ada',
    ])->assertForbidden();
});

test('starting appointment without complete assignment is denied for unassigned secretary and fails cleanly for admin', function () {
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => null,
        'staff_id' => null,
        'assigned_at' => null,
        'visitor_id' => $this->visitor->id,
        'status' => 'Approved',
    ]);

    $this->actingAs($this->secretary)
        ->post(route('appointments.start', $appointment))
        ->assertForbidden();

    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $response = $this->actingAs($admin)->post(route('appointments.start', $appointment));
    $response->assertSessionHas('error');
    expect($appointment->fresh()->status)->toBe('Approved');
});

test('when mail transport throws exception, feedback_email_sent_at remains null and appointment stays completed', function () {
    Log::shouldReceive('warning')
        ->once()
        ->withArgs(function ($message) {
            return str_contains($message, 'appointment feedback email failed');
        });

    Mail::shouldReceive('to')
        ->once()
        ->andThrow(new RuntimeException('SMTP Connection Timeout'));

    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->team->id,
        'staff_id' => $this->staff->id,
        'visitor_id' => $this->visitor->id,
        'assigned_at' => now(),
        'assigned_by' => $this->secretary->id,
        'status' => 'In Progress',
        'started_at' => now()->subHour(),
    ]);

    $workflowService = app(AppointmentWorkflowService::class);
    $workflowService->complete($appointment, actor: $this->secretary);

    $freshAppointment = $appointment->fresh();
    expect($freshAppointment->status)->toBe('Completed')
        ->and($freshAppointment->completed_at)->not->toBeNull()
        ->and($freshAppointment->feedback_token)->not->toBeNull()
        ->and($freshAppointment->feedback_email_sent_at)->toBeNull();
});

test('retry after mail transport failure sends email and sets feedback_email_sent_at without duplicate on subsequent calls', function () {
    $appointment = Appointment::factory()->create([
        'service_id' => $this->service->id,
        'team_id' => $this->team->id,
        'staff_id' => $this->staff->id,
        'visitor_id' => $this->visitor->id,
        'assigned_at' => now(),
        'assigned_by' => $this->secretary->id,
        'status' => 'In Progress',
        'started_at' => now()->subHour(),
    ]);

    $attempts = 0;

    $mockMailer = Mockery::mock();
    $mockMailer->shouldReceive('send')->andReturnUsing(function () use (&$attempts) {
        $attempts++;
        if ($attempts === 1) {
            throw new RuntimeException('Temporary SMTP Failure');
        }
    });

    Mail::shouldReceive('to')->andReturn($mockMailer);

    Log::shouldReceive('warning')->once();

    $workflowService = app(AppointmentWorkflowService::class);
    $workflowService->complete($appointment, actor: $this->secretary);

    // 1. First attempt failed: timestamp is null
    expect($appointment->fresh()->feedback_email_sent_at)->toBeNull();

    // 2. Second attempt (retry): succeeds, timestamp filled
    $workflowService->sendFeedbackEmail($appointment->fresh());
    expect($appointment->fresh()->feedback_email_sent_at)->not->toBeNull()
        ->and($attempts)->toBe(2);

    // 3. Third attempt (idempotent): does not re-send
    $workflowService->sendFeedbackEmail($appointment->fresh());
    expect($attempts)->toBe(2);
});
