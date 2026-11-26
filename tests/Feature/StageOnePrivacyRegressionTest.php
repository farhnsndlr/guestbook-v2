<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
    $this->travelTo(Carbon::parse('2026-10-05 10:00:00', 'Asia/Jakarta'));
});

afterEach(fn () => $this->travelBack());

function stageOneVisitorFixture(): array
{
    $user = User::factory()->create(['email' => 'visitor-stage-one@example.test']);
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);
    $service = Service::factory()->create(['is_active' => true]);
    $staffUser = User::factory()->create([
        'name' => 'Pegawai Rahasia Tahap Satu',
        'email' => 'pegawai-rahasia-stage-one@example.test',
    ]);
    $staff = Staff::factory()->create([
        'user_id' => $staffUser->id,
        'name' => 'Pegawai Rahasia Tahap Satu',
        'email' => 'pegawai-rahasia-stage-one@example.test',
        'is_active' => true,
    ]);
    $staff->services()->attach($service);

    return [$user, $visitor, $service, $staff];
}

function assertStageOneResponseDoesNotLeakStaff($response, Staff $staff): void
{
    $body = $response->getContent();

    expect($body)
        ->not->toContain($staff->name)
        ->not->toContain($staff->email)
        ->not->toContain($staff->id)
        ->not->toMatch('/"staff_(?:id|name)"\s*:/i')
        ->not->toMatch('/"staff"\s*:\s*(?!\[\s*\])/i')
        ->not->toMatch('/"pegawai(?:_id)?"\s*:/i')
        ->not->toMatch('/"team_id"\s*:/i');
}

test('public guestbook response and success flash do not leak staff identity', function () {
    Storage::fake('assignment-letters');
    [, , $service, $staff] = stageOneVisitorFixture();
    presentServiceTeam($service);

    $form = $this->get(route('guestbook.create'))->assertOk();
    assertStageOneResponseDoesNotLeakStaff($form, $staff);
    $form->assertInertia(fn (Assert $page) => $page->missing('staff'));

    $response = $this->post(route('guestbook.store'), [
        'registration_key' => (string) Str::uuid(),
        'nama_lengkap' => 'Pengunjung Privasi',
        'jenis_kelamin' => 'L',
        'alamat' => 'Jakarta',
        'jenis_identitas' => 'NIK',
        'nomor_identitas' => '3171000000000001',
        'telepon' => '081200000001',
        'email' => 'publik-privasi@example.test',
        'instansi' => 'Instansi Privasi',
        'jabatan' => 'Penguji',
        'layanan_id' => $service->id,
        'surat_tugas' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'),
    ])->assertSessionHasNoErrors()->assertSessionHas('success');

    expect(Visit::sole()->staff_id)->toBeNull();
    expect(session('guestbookVisit'))->not->toHaveKeys(['staff', 'staff_id', 'staff_name', 'pegawai', 'pegawai_id', 'team_id']);
    assertStageOneResponseDoesNotLeakStaff($response, $staff);
});

test('public guestbook rejects every assignment field without creating a visit', function (string $field, mixed $value) {
    [, , $service, $staff] = stageOneVisitorFixture();
    $payload = [
        'nama_lengkap' => 'Manipulator Publik', 'jenis_kelamin' => 'L', 'alamat' => 'Jakarta',
        'jenis_identitas' => 'NIK', 'nomor_identitas' => fake()->unique()->numerify('################'),
        'telepon' => '081200000002', 'email' => 'manipulator@example.test', 'instansi' => 'Instansi',
        'jabatan' => 'Penguji', 'layanan_id' => $service->id, $field => value($value),
    ];

    $this->post(route('guestbook.store'), $payload)->assertSessionHasErrors($field);
    expect(Visit::count())->toBe(0);
})->with([
    'staff_id' => ['staff_id', fn () => Staff::query()->value('id')],
    'pegawai_id' => ['pegawai_id', fn () => Staff::query()->value('id')],
    'team_id' => ['team_id', '00000000-0000-4000-8000-000000000001'],
    'nested staff_id' => ['staff_id', ['id' => '00000000-0000-4000-8000-000000000001']],
]);

test('visitor appointment pages dashboard history and feedback do not leak staff identity', function () {
    [$user, $visitor, $service, $staff] = stageOneVisitorFixture();
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'service_id' => $service->id, 'staff_id' => $staff->id,
        'status' => 'Completed', 'scheduled_at' => now()->subDay(), 'completed_at' => now(),
    ]);
    $feedback = Feedback::factory()->create(['appointment_id' => $appointment->id, 'visit_id' => null]);

    foreach ([
        'appointment create' => route('appointments.visitor.create'),
        'appointment show' => route('appointments.show', $appointment),
        'dashboard' => route('dashboard'),
        'history' => route('history.index'),
        'feedback index' => route('visitor.feedback.index'),
        'feedback show' => route('visitor.feedback.show', $feedback),
    ] as $channel => $url) {
        $response = $this->actingAs($user)->get($url)->assertOk();
        try {
            assertStageOneResponseDoesNotLeakStaff($response, $staff);
        } catch (Throwable $exception) {
            throw new RuntimeException("Kebocoran pada {$channel}", previous: $exception);
        }
    }
});

test('visitor appointment manipulation is rejected and preserves assignment atomically', function (string $field, mixed $value) {
    [$user, $visitor, $service, $staff] = stageOneVisitorFixture();
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'service_id' => $service->id, 'staff_id' => $staff->id,
        'status' => 'Pending', 'scheduled_at' => now()->addWeek(),
    ]);

    $this->actingAs($user)->put(route('appointments.update', $appointment), [
        'service_id' => $service->id,
        'scheduled_at' => now()->addDays(8)->format('Y-m-d\TH:i'),
        $field => value($value),
    ])->assertSessionHasErrors($field);

    expect($appointment->fresh()->staff_id)->toBe($staff->id)
        ->and($appointment->fresh()->service_id)->toBe($service->id);
})->with([
    'staff_id' => ['staff_id', fn () => Staff::query()->value('id')],
    'pegawai_id' => ['pegawai_id', fn () => Staff::query()->value('id')],
    'team_id' => ['team_id', '00000000-0000-4000-8000-000000000001'],
    'nested staff_id' => ['staff_id', ['id' => '00000000-0000-4000-8000-000000000001']],
]);

test('visitor service change clears assignment while same service preserves it', function () {
    [$user, $visitor, $service, $staff] = stageOneVisitorFixture();
    $otherService = Service::factory()->create(['is_active' => true]);
    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id, 'service_id' => $service->id, 'staff_id' => $staff->id,
        'status' => 'Pending', 'scheduled_at' => now()->addWeek(),
    ]);

    $this->actingAs($user)->put(route('appointments.update', $appointment), [
        'service_id' => $service->id, 'scheduled_at' => now('Asia/Jakarta')->addDays(8)->format('Y-m-d\TH:i'),
    ])->assertSessionHasNoErrors();
    expect($appointment->fresh()->staff_id)->toBe($staff->id);

    $this->actingAs($user)->put(route('appointments.update', $appointment), [
        'service_id' => $otherService->id, 'scheduled_at' => now('Asia/Jakarta')->addDays(9)->format('Y-m-d\TH:i'),
    ])->assertSessionHasNoErrors();
    expect($appointment->fresh()->service_id)->toBe($otherService->id)
        ->and($appointment->fresh()->staff_id)->toBeNull();
});
