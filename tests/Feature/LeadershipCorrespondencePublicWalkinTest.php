<?php

use App\Enums\RoleName;
use App\Enums\ServiceWorkflowType;
use App\Enums\VisitSource;
use App\Enums\VisitStatus;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\LeadershipServiceAvailabilityService;
use App\Services\MeetingAssignmentService;
use App\Services\RbacService;
use App\Services\VisitQueueService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
    Storage::fake('assignment-letters');

    // Freeze time to business hours on a Monday (10:00 WIB)
    $this->travelTo(now()->next('Monday')->setTimezone('Asia/Jakarta')->setTime(10, 0, 0));
});

afterEach(function () {
    $this->travelBack();
});

test('public walk-in leadership service creates unassigned registration and assigns only to SEKPRI team', function () {
    $sekpri = Team::firstOrCreate(
        ['code' => 'SEKPRI'],
        [
            'name' => 'Sekretariat Pimpinan',
            'is_active' => true,
        ]
    );

    $service = Service::updateOrCreate(
        ['code' => 'KORESPONDENSI-PIMPINAN'],
        [
            'name' => 'Korespondensi Pimpinan',
            'queue_prefix' => 'S',
            'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            'is_active' => true,
        ]
    );
    $service->teams()->syncWithoutDetaching([
        $sekpri->id => [
            'id' => (string) Str::uuid(),
            'is_active' => true,
        ],
    ]);

    $sekpriUser = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $sekpriStaff = Staff::factory()->create(['user_id' => $sekpriUser->id, 'is_active' => true]);
    TeamMembership::factory()->create([
        'team_id' => $sekpri->id,
        'staff_id' => $sekpriStaff->id,
        'is_active' => true,
    ]);

    TeamAttendance::factory()->create([
        'team_id' => $sekpri->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $availabilityService = app(LeadershipServiceAvailabilityService::class);
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $availabilityService->open($admin, now('Asia/Jakarta')->toDateString());

    $response = $this->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Budi Santoso',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jl. Medan Merdeka Barat No. 8, Jakarta',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345679999',
        'telepon' => '081234567890',
        'email' => 'budi.santoso@example.com',
        'instansi' => 'Universitas Indonesia',
        'jabatan' => 'Dosen',
        'layanan_id' => $service->id,
        'catatan' => 'Permohonan audiensi pimpinan',
        'surat_tugas' => UploadedFile::fake()->create('surat_tugas.pdf', 1024, 'application/pdf'),
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect();

    $visit = Visit::latest('id')->first();
    expect($visit)->not->toBeNull()
        ->and($visit->service_id)->toBe($service->id)
        ->and($visit->team_id)->toBeNull()
        ->and($visit->staff_id)->toBeNull()
        ->and($visit->ticket_number)->toBeNull();

    app(MeetingAssignmentService::class)->assign($visit, $sekpri, $sekpriStaff, $admin);
    $visit->refresh();

    expect($visit->team_id)->toBe($sekpri->id)
        ->and($visit->team->code)->toBe('SEKPRI')
        ->and($visit->staff_id)->toBe($sekpriStaff->id);
});

test('generated ticket uses WS prefix for walk-in leadership service upon official SEKPRI assignment', function () {
    $sekpri = Team::firstOrCreate(
        ['code' => 'SEKPRI'],
        [
            'name' => 'Sekretariat Pimpinan',
            'is_active' => true,
        ]
    );

    $service = Service::updateOrCreate(
        ['code' => 'KORESPONDENSI-PIMPINAN'],
        [
            'name' => 'Korespondensi Pimpinan',
            'queue_prefix' => 'S',
            'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            'is_active' => true,
        ]
    );
    $service->teams()->syncWithoutDetaching([
        $sekpri->id => [
            'id' => (string) Str::uuid(),
            'is_active' => true,
        ],
    ]);

    $sekpriUser = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $sekpriStaff = Staff::factory()->create(['user_id' => $sekpriUser->id, 'is_active' => true]);
    TeamMembership::factory()->create([
        'team_id' => $sekpri->id,
        'staff_id' => $sekpriStaff->id,
        'is_active' => true,
    ]);

    TeamAttendance::factory()->create([
        'team_id' => $sekpri->id,
        'attendance_date' => now('Asia/Jakarta')->toDateString(),
        'status' => 'present',
    ]);

    $availabilityService = app(LeadershipServiceAvailabilityService::class);
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);
    $availabilityService->open($admin, now('Asia/Jakarta')->toDateString());

    $response = $this->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Dewi Lestari',
        'jenis_kelamin' => 'P',
        'alamat' => 'Jl. Salemba Raya No. 4, Jakarta',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171012345678888',
        'telepon' => '081234567891',
        'email' => 'dewi.lestari@example.com',
        'instansi' => 'ITB',
        'jabatan' => 'Peneliti',
        'layanan_id' => $service->id,
        'catatan' => 'Penyampaian undangan kenegaraan',
        'surat_tugas' => UploadedFile::fake()->create('surat_tugas.pdf', 1024, 'application/pdf'),
    ]);

    $response->assertSessionHasNoErrors();

    $visit = Visit::latest('id')->first();
    expect($visit->ticket_number)->toBeNull();

    app(MeetingAssignmentService::class)->assign($visit, $sekpri, $sekpriStaff, $admin);

    expect($visit->fresh()->ticket_number)->toBe('WS-01');
});

test('missing SEKPRI mapping stays unassigned at registration and fails loudly during assignment', function () {
    // Layanan leadership dibuat TANPA mapping team SEKPRI
    $service = Service::factory()->create([
        'code' => 'KORESPONDENSI-UNMAPPED',
        'name' => 'Korespondensi Tanpa Tim',
        'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
        'is_active' => true,
    ]);

    $sekpri = Team::firstOrCreate(
        ['code' => 'SEKPRI'],
        [
            'name' => 'Sekretariat Pimpinan',
            'is_active' => true,
        ]
    );
    $sekpriUser = User::factory()->create()->assignRole(RoleName::LEADERSHIP_SECRETARY->value);
    $sekpriStaff = Staff::factory()->create(['user_id' => $sekpriUser->id, 'is_active' => true]);
    TeamMembership::factory()->create([
        'team_id' => $sekpri->id,
        'staff_id' => $sekpriStaff->id,
        'is_active' => true,
    ]);

    $queueService = app(VisitQueueService::class);
    $visitor = Visitor::factory()->create();

    $visit = $queueService->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'visit_source' => VisitSource::WALK_IN->value,
        'visit_status' => VisitStatus::CREATED->value,
    ]);

    expect($visit->team_id)->toBeNull()
        ->and($visit->ticket_number)->toBeNull();

    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR->value);

    expect(fn () => app(MeetingAssignmentService::class)->assign($visit, $sekpri, $sekpriStaff, $admin))
        ->toThrow(InvalidArgumentException::class);

    expect($visit->fresh()->team_id)->toBeNull()
        ->and($visit->fresh()->ticket_number)->toBeNull();
});
