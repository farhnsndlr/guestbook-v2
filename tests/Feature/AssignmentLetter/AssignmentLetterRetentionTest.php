<?php

use App\Models\Appointment;
use App\Models\AssignmentLetter;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
    Storage::fake('assignment-letters');
});

test('soft deleting an appointment preserves assignment letter record and physical file in storage', function () {
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $appointment = Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'status' => 'Pending',
    ]);

    $filePath = "appointment-letters/{$appointment->id}.pdf";
    Storage::disk('assignment-letters')->put($filePath, 'pdf-archive-content');

    $letter = $appointment->assignmentLetter()->create([
        'file_path' => $filePath,
        'file_name' => 'surat-arsip-app.pdf',
        'file_size' => 2048,
    ]);

    // Soft delete appointment
    $appointment->delete();

    expect($appointment->trashed())->toBeTrue();

    // Verify assignment letter row is intact (not soft-deleted or removed)
    $retrievedLetter = AssignmentLetter::find($letter->id);
    expect($retrievedLetter)->not->toBeNull()
        ->and($retrievedLetter->trashed())->toBeFalse()
        ->and($retrievedLetter->file_path)->toBe($filePath);

    // Verify physical file remains intact on private disk
    Storage::disk('assignment-letters')->assertExists($filePath);
});

test('soft deleting a visit preserves assignment letter record and physical file in storage', function () {
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_status' => 'Created',
    ]);

    $filePath = "visit-letters/{$visit->id}.pdf";
    Storage::disk('assignment-letters')->put($filePath, 'pdf-archive-visit');

    $letter = $visit->assignmentLetter()->create([
        'file_path' => $filePath,
        'file_name' => 'surat-arsip-visit.pdf',
        'file_size' => 1024,
    ]);

    // Soft delete visit
    $visit->delete();

    expect($visit->trashed())->toBeTrue();

    // Verify assignment letter row is intact
    $retrievedLetter = AssignmentLetter::find($letter->id);
    expect($retrievedLetter)->not->toBeNull()
        ->and($retrievedLetter->trashed())->toBeFalse()
        ->and($retrievedLetter->file_path)->toBe($filePath);

    // Verify physical file remains intact on private disk
    Storage::disk('assignment-letters')->assertExists($filePath);
});
