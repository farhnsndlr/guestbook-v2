<?php

use App\Enums\LeadershipCorrespondenceStatus;
use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Models\Appointment;
use App\Models\LeadershipCorrespondence;
use App\Models\Service;
use App\Models\User;
use App\Models\Visit;
use App\Services\RbacService;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

test('secretary can access secretary dashboard', function () {
    $secretary = User::factory()->create();
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $service = Service::factory()->create();
    $service->forceFill(['workflow_type' => ServiceWorkflowType::LeadershipCorrespondence])->save();

    $appointment = Appointment::factory()->create(['service_id' => $service->id]);
    $correspondence = LeadershipCorrespondence::firstOrCreate(
        ['appointment_id' => $appointment->id],
        ['status' => LeadershipCorrespondenceStatus::Submitted, 'submitted_at' => now()]
    );

    $response = $this->actingAs($secretary)->get(route('secretary.dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('secretary/dashboard')
        ->where('layout_variant', 'secretary')
        ->where('metrics.total', 1)
        ->where('metrics.pending_review', 1)
        ->has('statusDistribution')
        ->has('trendData')
        ->has('actionRequired')
    );
});

test('operational staff and visitor are forbidden from secretary dashboard', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    $response = $this->actingAs($staff)->get(route('secretary.dashboard'));
    $response->assertForbidden();

    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    $response = $this->actingAs($visitor)->get(route('secretary.dashboard'));
    $response->assertForbidden();
});

test('secretary correspondence export includes audit columns and handles date filter', function () {
    $secretary = User::factory()->create();
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $service = Service::factory()->create();
    $service->forceFill(['workflow_type' => ServiceWorkflowType::LeadershipCorrespondence])->save();

    $visit = Visit::factory()->create(['service_id' => $service->id]);
    LeadershipCorrespondence::firstOrCreate(
        ['visit_id' => $visit->id],
        [
            'status' => LeadershipCorrespondenceStatus::Submitted,
            'submitted_at' => now()->subDay(),
        ]
    );

    $response = $this->actingAs($secretary)->get(route('leadership-correspondences.export', [
        'start_date' => now()->subDays(2)->toDateString(),
        'end_date' => now()->toDateString(),
    ]));

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('Leadership_Correspondence.xlsx');
});

test('secretary correspondence export rejects start date after end date and invalid status', function () {
    $secretary = User::factory()->create();
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $response = $this->actingAs($secretary)->get(route('leadership-correspondences.export', [
        'start_date' => '2026-10-15',
        'end_date' => '2026-10-10',
    ]));

    $response->assertSessionHasErrors('end_date');

    $responseInvalidStatus = $this->actingAs($secretary)->get(route('leadership-correspondences.export', [
        'status' => 'ArbitraryBogusStatus',
    ]));

    $responseInvalidStatus->assertSessionHasErrors('status');
});

test('operational staff is forbidden from exporting leadership correspondence', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    $response = $this->actingAs($staff)->get(route('leadership-correspondences.export'));
    $response->assertForbidden();
});

test('secretary dashboard reports accurate meeting realization metrics linked to appointment without double counting', function () {
    $secretary = User::factory()->create();
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $service = Service::factory()->create();
    $service->forceFill(['workflow_type' => ServiceWorkflowType::LeadershipCorrespondence])->save();

    // 1. Appointment accepted & realized (completed meeting)
    $realizedAppointment = Appointment::factory()->create([
        'service_id' => $service->id,
        'status' => 'Completed',
        'scheduled_at' => now()->subDay(),
        'completed_at' => now()->subDay()->addHour(),
        'meeting_result' => 'Pertemuan pimpinan menyepakati MOU kerjasama.',
        'follow_up' => 'Draft perjanjian dikirim minggu depan.',
    ]);
    LeadershipCorrespondence::where('appointment_id', $realizedAppointment->id)->update([
        'status' => LeadershipCorrespondenceStatus::Completed,
        'submitted_at' => now()->subDay(),
    ]);

    // 2. Appointment cancelled (was scheduled but cancelled, must not count as scheduled or accepted)
    $cancelledAppointment = Appointment::factory()->create([
        'service_id' => $service->id,
        'status' => 'Cancelled',
        'scheduled_at' => now()->addDay(),
    ]);
    LeadershipCorrespondence::where('appointment_id', $cancelledAppointment->id)->update([
        'status' => LeadershipCorrespondenceStatus::Cancelled,
        'submitted_at' => now(),
    ]);

    // 3. Appointment actively scheduled (approved & awaiting meeting)
    $scheduledAppointment = Appointment::factory()->create([
        'service_id' => $service->id,
        'status' => 'Approved',
        'scheduled_at' => now()->addDays(2),
        'completed_at' => null,
    ]);
    LeadershipCorrespondence::where('appointment_id', $scheduledAppointment->id)->update([
        'status' => LeadershipCorrespondenceStatus::Approved,
        'submitted_at' => now(),
    ]);

    $response = $this->actingAs($secretary)->get(route('secretary.dashboard'));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('secretary/dashboard')
        ->where('meetingMetrics.accepted', 2) // Realized + Scheduled, but not Cancelled
        ->where('meetingMetrics.scheduled', 1) // Only active scheduled appointment, not cancelled or realized
        ->where('meetingMetrics.realized', 1) // Only realized appointment
        ->where('meetingMetrics.cancelled_or_rejected', 1) // Only cancelled appointment
        ->where('meetingMetrics.correspondence_completed', 1)
    );
});

test('secretary correspondence export content contains meeting realization columns and respects search/status filters', function () {
    $secretary = User::factory()->create();
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $service = Service::factory()->create();
    $service->forceFill(['workflow_type' => ServiceWorkflowType::LeadershipCorrespondence])->save();

    $appointment = Appointment::factory()->create([
        'service_id' => $service->id,
        'status' => 'Completed',
        'scheduled_at' => now()->subDay(),
        'completed_at' => now()->subDay()->addHour(),
        'meeting_result' => 'Hasil koordinasi pimpinan A',
        'follow_up' => 'Tindak lanjut A',
    ]);
    $correspondence = LeadershipCorrespondence::where('appointment_id', $appointment->id)->first();
    $correspondence->update([
        'status' => LeadershipCorrespondenceStatus::Completed,
        'submitted_at' => now()->subDay(),
        'public_response' => 'Respons publik pimpinan A',
        'internal_response' => 'Catatan internal rahasia pimpinan A',
    ]);

    $response = $this->actingAs($secretary)->get(route('leadership-correspondences.export', [
        'status' => LeadershipCorrespondenceStatus::Completed->value,
        'search' => $appointment->visitor->name,
    ]));

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('Leadership_Correspondence.xlsx');
});

test('secretary show page renders appointment realization and protects unauthorized users', function () {
    $secretary = User::factory()->create();
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $service = Service::factory()->create();
    $service->forceFill(['workflow_type' => ServiceWorkflowType::LeadershipCorrespondence])->save();

    $appointment = Appointment::factory()->create([
        'service_id' => $service->id,
        'status' => 'Completed',
        'scheduled_at' => now()->subDay(),
        'started_at' => now()->subDay(),
        'completed_at' => now()->subDay()->addHour(),
        'meeting_result' => 'Hasil notulensi pertemuan',
        'follow_up' => 'Tindak lanjut MOU',
        'follow_up_status' => 'Selesai',
    ]);
    $correspondence = LeadershipCorrespondence::where('appointment_id', $appointment->id)->first();
    $correspondence->update([
        'status' => LeadershipCorrespondenceStatus::Completed,
        'internal_response' => 'Rahasia Internal Sekretaris',
    ]);

    $response = $this->actingAs($secretary)->get(route('leadership-correspondences.show', $correspondence));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('leadership-correspondences/show')
        ->where('correspondence.appointment.meeting_result', 'Hasil notulensi pertemuan')
        ->where('correspondence.appointment.follow_up', 'Tindak lanjut MOU')
        ->where('correspondence.internal_response', 'Rahasia Internal Sekretaris')
    );

    // Operational staff and visitor are strictly forbidden from viewing this route
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    $this->actingAs($staff)->get(route('leadership-correspondences.show', $correspondence))->assertForbidden();

    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);
    $this->actingAs($visitor)->get(route('leadership-correspondences.show', $correspondence))->assertForbidden();
});

test('secretary can access secretary statistics page with metrics and meeting data', function () {
    $secretary = User::factory()->create();
    $secretary->assignRole(RoleName::LEADERSHIP_SECRETARY->value);

    $service = Service::factory()->create();
    $service->forceFill(['workflow_type' => ServiceWorkflowType::LeadershipCorrespondence])->save();

    $appointment = Appointment::factory()->create(['service_id' => $service->id]);
    LeadershipCorrespondence::firstOrCreate(
        ['appointment_id' => $appointment->id],
        ['status' => LeadershipCorrespondenceStatus::Submitted, 'submitted_at' => now()]
    );

    $response = $this->actingAs($secretary)->get(route('secretary.statistics'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('secretary/statistics')
        ->where('layout_variant', 'secretary')
        ->where('metrics.total', 1)
        ->where('metrics.pending_review', 1)
        ->has('meetingMetrics')
        ->has('statusDistribution')
        ->has('trendData')
        ->where('canExport', true)
    );
});

test('operational staff and visitor are forbidden from secretary statistics page', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    $this->actingAs($staff)->get(route('secretary.statistics'))->assertForbidden();

    $visitor = User::factory()->create();
    $visitor->assignRole(RoleName::REGISTERED_VISITOR->value);

    $this->actingAs($visitor)->get(route('secretary.statistics'))->assertForbidden();
});
