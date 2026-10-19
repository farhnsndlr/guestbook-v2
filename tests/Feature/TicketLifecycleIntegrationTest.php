<?php

use App\Models\Service;
use App\Models\ServiceHour;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\MeetingAssignmentService;
use App\Services\PublicGuestbookService;
use App\Services\RbacService;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use App\Services\VisitQueueService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
});

test('public registration retries return one unnumbered record', function (): void {
    $this->travelTo(Carbon::parse('2026-10-19 10:00:00', 'Asia/Jakarta'));
    ServiceHour::query()->updateOrCreate(['day_of_week' => 1], ['is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00']);
    $service = Service::factory()->create();
    presentServiceTeam($service);
    $data = ['registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Test Visitor', 'jenis_kelamin' => 'L', 'alamat' => 'Test',
        'jenis_identitas' => 'KTP', 'nomor_identitas' => '1234567890123456', 'telepon' => '08123456789',
        'email' => 'visitor@example.test', 'instansi' => 'Test', 'jabatan' => 'Test', 'layanan_id' => $service->id];
    $registration = app(PublicGuestbookService::class);
    $first = $registration->registerWalkIn($data);
    $second = $registration->registerWalkIn($data);
    expect($first->id)->toBe($second->id)->and($first->ticket_number)->toBeNull()
        ->and(Visit::count())->toBe(1)->and($second->wasRecentlyCreated)->toBeFalse();
    $data['nama_lengkap'] = 'Changed';
    expect(fn () => $registration->registerWalkIn($data))->toThrow(ValidationException::class);
});

test('public response returns a registration reference without a placeholder ticket', function (): void {
    $this->travelTo(Carbon::parse('2026-10-19 10:00:00', 'Asia/Jakarta'));
    Storage::fake('assignment-letters');
    ServiceHour::query()->updateOrCreate(['day_of_week' => 1], ['is_active' => true, 'open_time' => '08:00', 'close_time' => '16:00']);
    $service = Service::factory()->create();
    presentServiceTeam($service);
    app(RbacService::class)->syncRolesAndPermissions();
    $payload = ['registration_key' => (string) Str::uuid(), 'nama_lengkap' => 'Test Visitor',
        'jenis_kelamin' => 'L', 'alamat' => 'Test', 'jenis_identitas' => 'NIK',
        'nomor_identitas' => '1234567890123456', 'telepon' => '08123456789', 'email' => 'test@example.test',
        'instansi' => 'Test', 'jabatan' => 'Test', 'layanan_id' => $service->id,
        'surat_tugas' => UploadedFile::fake()->create('letter.pdf', 1, 'application/pdf')];
    $this->post(route('guestbook.store'), $payload)->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('error')
        ->assertSessionHas('guestbookVisit', fn (array $data): bool => $data['registration_status'] === 'waiting_pic' && $data['ticket_number'] === null && isset($data['registration_reference']));
});

test('registration assignment issuance reassignment and retry preserve one logical ticket', function (): void {
    $service = Service::factory()->create(['queue_prefix' => 'T']);
    $first = presentServiceTeam($service);
    $second = presentServiceTeam($service);
    $a = Staff::factory()->create(['user_id' => null]);
    $b = Staff::factory()->create(['user_id' => null]);
    foreach ([[$first, $a], [$second, $b]] as [$team, $staff]) {
        app(TeamManagementService::class)->addMember($team, $staff);
        app(StaffAssignmentService::class)->assign($staff, $service->id);
    }
    $visit = app(VisitQueueService::class)->create([
        'visitor_id' => Visitor::factory()->create()->id, 'service_id' => $service->id,
        'visit_source' => 'Walk-in', 'visit_status' => 'Created',
    ]);
    expect($visit->ticket_number)->toBeNull()->and($visit->queueLabel())->toStartWith('Registrasi ');
    $actor = User::factory()->create();
    $assignment = app(MeetingAssignmentService::class);
    expect(fn () => $assignment->assign($visit, $first, $a, $actor))->toThrow(ValidationException::class);
    expect($visit->fresh()->staff_id)->toBeNull()->and($visit->assignmentHistories()->count())->toBe(0);
    DB::table('service_queue_counters')->insert([
        'queue_date' => now('Asia/Jakarta')->toDateString(), 'queue_type' => 'walk_in',
        'service_id' => $service->id, 'last_number' => 0,
    ]);
    $assignment->assign($visit, $first, $a, $actor);
    $snapshot = $visit->fresh()->only(['ticket_number', 'issued_team_id', 'ticket_issued_at', 'ticket_issuance_id']);
    expect($snapshot['ticket_number'])->toBe('WT-01');
    $assignment->assign($visit->fresh(), $first, $a, $actor);
    expect($visit->assignmentHistories()->count())->toBe(1);
    $assignment->assign($visit->fresh(), $second, $b, $actor, 'Alih tim');
    $assignment->assign($visit->fresh(), $first, $a, $actor, 'Kembali');
    expect($visit->fresh()->only(array_keys($snapshot)))->toEqual($snapshot)
        ->and($visit->assignmentHistories()->count())->toBe(3)
        ->and(DB::table('service_ticket_issuances')->count())->toBe(1)
        ->and(DB::table('service_queue_counters')->value('last_number'))->toBe(1);
});
