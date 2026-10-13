<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
    Storage::fake('assignment-letters');
});

function workflowVisit(string $status = 'Created'): array
{
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => $status,
        'queue_date' => today(config('app.timezone')),
        'queue_type' => 'walk_in',
        'queue_number' => random_int(1000, 999999),
    ]);

    Storage::disk('assignment-letters')->put("visit-letters/{$visit->id}.pdf", 'pdf-content');
    $visit->assignmentLetter()->create([
        'file_path' => "visit-letters/{$visit->id}.pdf",
        'file_name' => 'surat-tugas.pdf',
        'file_size' => 1024,
    ]);

    return [$visit, $staff];
}

test('walk in follows verify start and complete flow without separate queue actions', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visit] = workflowVisit();
    $queueNumber = $visit->queue_number;

    $this->actingAs($admin)->post(route('visits.verify', $visit))->assertSessionHas('success');
    expect($visit->fresh()->visit_status)->toBe('Verified')
        ->and($visit->queue_number)->toBe($queueNumber);

    $this->post(route('visits.start-service', $visit))->assertSessionHas('success');
    $visit->refresh();
    expect($visit->visit_status)->toBe('In Service')
        ->and($visit->started_at)->not->toBeNull();

    $this->post(route('visits.complete', $visit))->assertSessionHas('success');
    $visit->refresh();
    expect($visit->visit_status)->toBe('Completed')
        ->and($visit->completed_at)->not->toBeNull()
        ->and($visit->logs)->toHaveCount(3);
});

test('service cannot start before verification', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visit] = workflowVisit();

    $this->actingAs($admin)->post(route('visits.start-service', $visit))
        ->assertSessionHas('error');

    expect($visit->fresh()->visit_status)->toBe('Created')
        ->and($visit->started_at)->toBeNull();
});

test('legacy checked in and waiting visits can start without changing historical timestamps', function (string $status) {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visit] = workflowVisit($status);
    $arrivedAt = now()->subHour()->startOfSecond();
    $visit->update(['arrived_at' => $arrivedAt]);

    $this->actingAs($admin)->post(route('visits.start-service', $visit))->assertSessionHas('success');

    expect($visit->fresh()->visit_status)->toBe('In Service')
        ->and($visit->arrived_at->equalTo($arrivedAt))->toBeTrue();
})->with(['Checked-in', 'Waiting']);

test('repeated verification does not change queue allocation or duplicate logs', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visit] = workflowVisit();
    $queue = [$visit->queue_date?->toDateString(), $visit->queue_type, $visit->queue_number];

    $this->actingAs($admin)->post(route('visits.verify', $visit))->assertSessionHas('success');
    $this->post(route('visits.verify', $visit))->assertSessionHas('error');
    $visit->refresh();

    expect([$visit->queue_date?->toDateString(), $visit->queue_type, $visit->queue_number])->toBe($queue)
        ->and($visit->logs)->toHaveCount(1);
});

test('staff cannot process another staff assignment', function () {
    [$visit] = workflowVisit('Verified');
    $otherStaff = Staff::factory()->create(['is_active' => true]);
    $user = User::factory()->create()->assignRole(RoleName::STAFF);
    $otherStaff->update(['user_id' => $user->id]);

    $this->actingAs($user)->post(route('visits.start-service', $visit))->assertForbidden();
    expect($visit->fresh()->visit_status)->toBe('Verified');
});

test('detail exposes only new workflow actions', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$created] = workflowVisit();
    [$verified] = workflowVisit('Verified');

    $this->actingAs($admin)->get(route('visits.show', $created))
        ->assertInertia(fn (Assert $page) => $page
            ->where('transitions.can_verify', true)
            ->missing('transitions.can_check_in')
            ->missing('transitions.can_waiting')
            ->missing('transitions.can_enqueue'));

    $this->get(route('visits.show', $verified))
        ->assertInertia(fn (Assert $page) => $page->where('transitions.can_start_service', true));
});

test('visit verification fails if assignment letter relation missing', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visit] = workflowVisit();
    $visit->assignmentLetter()->delete();

    $this->actingAs($admin)->post(route('visits.verify', $visit))
        ->assertSessionHas('error', 'Surat tugas belum tersedia.');

    expect($visit->fresh()->visit_status)->toBe('Created');
});

test('visit verification fails if physical file missing from storage', function () {
    $admin = User::factory()->create()->assignRole(RoleName::ADMINISTRATOR);
    [$visit] = workflowVisit();
    Storage::disk('assignment-letters')->delete("visit-letters/{$visit->id}.pdf");

    $this->actingAs($admin)->post(route('visits.verify', $visit))
        ->assertSessionHas('error', 'Berkas surat tugas tidak ditemukan atau tidak dapat diverifikasi.');

    expect($visit->fresh()->visit_status)->toBe('Created');
});
