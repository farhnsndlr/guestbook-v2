<?php

use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Services\MeetingAssignmentService;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use App\Services\VisitQueueService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

test('future appointment and child share one issuance without attendance today', function (): void {
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
    $service = Service::factory()->create(['queue_prefix' => 'T']);
    $team = Team::factory()->create();
    $staff = Staff::factory()->create(['user_id' => null]);
    app(TeamManagementService::class)->mapService($team, $service);
    app(TeamManagementService::class)->addMember($team, $staff);
    app(StaffAssignmentService::class)->assign($staff, $service->id);
    $appointment = Appointment::factory()->create(['service_id' => $service->id, 'staff_id' => null,
        'team_id' => null, 'ticket_lifecycle_version' => 1, 'ticket_number' => null, 'scheduled_at' => now()->addDays(4)]);
    DB::table('service_queue_counters')->insert(['service_id' => $service->id,
        'queue_date' => $appointment->scheduled_at->timezone('Asia/Jakarta')->toDateString(), 'queue_type' => 'appointment', 'last_number' => 0]);
    app(MeetingAssignmentService::class)->assign($appointment, $team, $staff, User::factory()->create());
    $appointment->refresh();
    $child = app(VisitQueueService::class)->createForAppointment($appointment);
    $retry = app(VisitQueueService::class)->createForAppointment($appointment);
    expect($child->id)->toBe($retry->id)->and($child->ticket_number)->toBe('AT-01')
        ->and($child->ticket_issuance_id)->toBe($appointment->ticket_issuance_id)
        ->and($child->issued_team_id)->toBe($appointment->issued_team_id)
        ->and($child->ticket_issued_at->equalTo($appointment->ticket_issued_at))->toBeTrue()
        ->and(DB::table('service_ticket_issuances')->count())->toBe(1);
});
