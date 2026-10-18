<?php

use App\Enums\AppointmentStatus;
use App\Enums\LeadershipCorrespondenceStatus;
use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\LeadershipCorrespondence;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visitor;
use App\Services\AppointmentReminderService;
use App\Services\AppointmentWorkflowService;
use App\Services\LeadershipCorrespondenceService;
use App\Services\NotificationService;
use App\Services\RbacService;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
    app(RbacService::class)->syncRolesAndPermissions();

    $this->service = Service::factory()->create(['name' => 'Layanan Privasi Log', 'is_active' => true]);
    $this->team = Team::factory()->create(['is_active' => true]);
    $this->team->services()->attach($this->service, ['id' => (string) Str::uuid(), 'is_active' => true]);

    $this->staff = Staff::factory()->create(['email' => 'staf.privasi@ditdaya.test', 'is_active' => true]);
    app(TeamManagementService::class)->addMember($this->team, $this->staff);
    app(StaffAssignmentService::class)->assign($this->staff, $this->service->id);

    $this->visitor = Visitor::factory()->create(['email' => 'pengunjung.privasi@ditdaya.test']);
});

test('appointment reminder visitor mail failure logs internal id without leaking recipient email or raw error message', function (): void {
    $sensitiveMessage = 'SMTP Connect() failed to sensitive-visitor@secret-domain.test with token=SECRET_TOKEN_XYZ';

    $appointment = Appointment::factory()->create([
        'staff_id' => $this->staff->id,
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->service->id,
        'scheduled_at' => Carbon::today('Asia/Jakarta')->addDay()->setTime(10, 0),
        'status' => AppointmentStatus::APPROVED->value,
    ]);

    Mail::shouldReceive('send')
        ->andReturnUsing(function ($mail) use ($sensitiveMessage) {
            if ($mail->hasTo('pengunjung.privasi@ditdaya.test')) {
                throw new RuntimeException($sensitiveMessage);
            }

            return null;
        });

    Log::shouldReceive('warning')
        ->once()
        ->with('Appointment visitor reminder mail failed', Mockery::on(function (array $context) use ($appointment): bool {
            // Must contain operational context
            expect($context)->toHaveKey('appointment_id')
                ->and($context['appointment_id'])->toBe($appointment->id)
                ->and($context)->toHaveKey('exception')
                ->and($context['exception'])->toBe(RuntimeException::class);

            // Must NOT contain sensitive data
            expect($context)->not->toHaveKey('recipient_email')
                ->and($context)->not->toHaveKey('error');

            $contextString = json_encode($context);
            expect($contextString)->not->toContain('sensitive-visitor@secret-domain.test')
                ->and($contextString)->not->toContain('SECRET_TOKEN_XYZ')
                ->and($contextString)->not->toContain('pengunjung.privasi@ditdaya.test');

            return true;
        }));

    // Other logs if any
    Log::shouldReceive('info')->zeroOrMoreTimes();
    Log::shouldReceive('warning')->zeroOrMoreTimes();

    $stats = app(AppointmentReminderService::class)->sendReminders(Carbon::today('Asia/Jakarta')->addDay());
    expect($stats['failed'])->toBe(1);
});

test('appointment reminder staff mail failure logs internal ids without leaking staff email or transport error', function (): void {
    $sensitiveMessage = 'Connection refused by mailserver staf-secret@smtp-internal.test with password=SUPER_SECRET_PWD';

    $appointment = Appointment::factory()->create([
        'staff_id' => $this->staff->id,
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->service->id,
        'scheduled_at' => Carbon::today('Asia/Jakarta')->addDay()->setTime(10, 0),
        'status' => AppointmentStatus::APPROVED->value,
        'visitor_reminder_sent_at' => now(), // Visitor already sent, only staff pending
    ]);

    Mail::shouldReceive('send')
        ->andReturnUsing(function () use ($sensitiveMessage) {
            throw new RuntimeException($sensitiveMessage);
        });

    Log::shouldReceive('warning')
        ->once()
        ->with('Appointment staff reminder mail failed', Mockery::on(function (array $context) use ($appointment): bool {
            expect($context)->toHaveKey('appointment_id')
                ->and($context['appointment_id'])->toBe($appointment->id)
                ->and($context)->toHaveKey('staff_id')
                ->and($context['staff_id'])->toBe($this->staff->id)
                ->and($context)->toHaveKey('exception')
                ->and($context['exception'])->toBe(RuntimeException::class);

            expect($context)->not->toHaveKey('recipient_email')
                ->and($context)->not->toHaveKey('error');

            $contextString = json_encode($context);
            expect($contextString)->not->toContain('staf-secret@smtp-internal.test')
                ->and($contextString)->not->toContain('SUPER_SECRET_PWD')
                ->and($contextString)->not->toContain('staf.privasi@ditdaya.test');

            return true;
        }));

    Log::shouldReceive('info')->zeroOrMoreTimes();
    Log::shouldReceive('warning')->zeroOrMoreTimes();

    $stats = app(AppointmentReminderService::class)->sendReminders(Carbon::today('Asia/Jakarta')->addDay());
    expect($stats['failed'])->toBe(1);
});

test('leadership correspondence mail failure logs record id without leaking raw exception or notes', function (): void {
    $sensitiveMessage = 'Transport timeout while mailing secret-citizen@gov.test regarding confidential notes';

    $appointment = Appointment::factory()->create([
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->service->id,
    ]);

    $correspondence = LeadershipCorrespondence::create([
        'appointment_id' => $appointment->id,
        'status' => LeadershipCorrespondenceStatus::Submitted,
        'submitted_at' => now(),
    ]);

    Mail::shouldReceive('to->send')
        ->andReturnUsing(function () use ($sensitiveMessage) {
            throw new RuntimeException($sensitiveMessage);
        });

    Log::shouldReceive('warning')
        ->once()
        ->with('leadership correspondence owner notification failed', Mockery::on(function (array $context) use ($correspondence): bool {
            expect($context)->toHaveKey('id')
                ->and($context['id'])->toBe($correspondence->id)
                ->and($context)->toHaveKey('exception')
                ->and($context['exception'])->toBe(RuntimeException::class);

            expect($context)->not->toHaveKey('error');

            $contextString = json_encode($context);
            expect($contextString)->not->toContain('secret-citizen@gov.test')
                ->and($contextString)->not->toContain('confidential');

            return true;
        }));

    Log::shouldReceive('info')->zeroOrMoreTimes();
    Log::shouldReceive('warning')->zeroOrMoreTimes();

    $sekpri = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    app(LeadershipCorrespondenceService::class)->verify($correspondence, $sekpri);
});

test('appointment feedback email failure logs appointment id without leaking recipient email or raw message', function (): void {
    $sensitiveMessage = 'SMTP error on visitor-feedback@private-inbox.test with session token=SECRET_SESSION_TOKEN';

    $appointment = Appointment::factory()->create([
        'staff_id' => $this->staff->id,
        'visitor_id' => $this->visitor->id,
        'service_id' => $this->service->id,
        'status' => 'In Progress',
        'started_at' => now()->subHour(),
    ]);

    Mail::shouldReceive('to->send')
        ->andReturnUsing(function () use ($sensitiveMessage) {
            throw new RuntimeException($sensitiveMessage);
        });

    Log::shouldReceive('warning')
        ->once()
        ->with('appointment feedback email failed', Mockery::on(function (array $context) use ($appointment): bool {
            expect($context)->toHaveKey('appointment_id')
                ->and($context['appointment_id'])->toBe($appointment->id)
                ->and($context)->toHaveKey('exception')
                ->and($context['exception'])->toBe(RuntimeException::class);

            expect($context)->not->toHaveKey('error');

            $contextString = json_encode($context);
            expect($contextString)->not->toContain('visitor-feedback@private-inbox.test')
                ->and($contextString)->not->toContain('SECRET_SESSION_TOKEN');

            return true;
        }));

    Log::shouldReceive('info')->zeroOrMoreTimes();
    Log::shouldReceive('warning')->zeroOrMoreTimes();

    app(AppointmentWorkflowService::class)->complete($appointment, 'Selesai pelayanan', $this->staff);
});

test('notification service dispatch email failure logs safe operational context without recipient email', function (): void {
    $sensitiveMessage = 'Mailer error for staf-internal@domain.test: timeout 30s';

    Mail::shouldReceive('send')
        ->andReturnUsing(function () use ($sensitiveMessage) {
            throw new RuntimeException($sensitiveMessage);
        });

    Log::shouldReceive('warning')
        ->once()
        ->with('mail notification failed', Mockery::on(function (array $context): bool {
            expect($context)->toHaveKey('type')
                ->and($context)->toHaveKey('exception')
                ->and($context['exception'])->toBe(RuntimeException::class);

            expect($context)->not->toHaveKey('recipient_email')
                ->and($context)->not->toHaveKey('error');

            $contextString = json_encode($context);
            expect($contextString)->not->toContain('staf-internal@domain.test')
                ->and($contextString)->not->toContain('timeout 30s');

            return true;
        }));

    Log::shouldReceive('info')->zeroOrMoreTimes();
    Log::shouldReceive('warning')->zeroOrMoreTimes();

    app(NotificationService::class)->notifyStaff(
        $this->staff,
        NotificationService::TYPE_APPOINTMENT_CREATED,
        'Judul',
        'Pesan',
        'http://localhost',
    );
});
