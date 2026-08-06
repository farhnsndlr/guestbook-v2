<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
    Storage::fake('assignment-letters');

    // Ensure storage directory exists
    if (! Storage::disk('assignment-letters')->exists('.')) {
        Storage::disk('assignment-letters')->makeDirectory('');
    }
});

function letterSetup(): array
{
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

    return [$appointment];
}

test('staff can upload a PDF assignment letter to an appointment', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    [$appointment] = letterSetup();

    $pdf = UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf');

    $response = $this->actingAs($staff)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $pdf,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $appointment->refresh();
    expect($appointment->assignmentLetter)->not->toBeNull();
    expect($appointment->assignmentLetter->file_name)->toBe('surat-tugas.pdf');

    // File stored successfully
    Storage::disk('assignment-letters')->assertExists($appointment->assignmentLetter->file_path);
});

test('upload rejects non-PDF files', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    [$appointment] = letterSetup();

    $image = UploadedFile::fake()->image('foto.png');

    $response = $this->actingAs($staff)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $image,
    ]);

    $response->assertSessionHasErrors('letter');
});

test('uploading a new letter replaces the existing one', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    [$appointment] = letterSetup();

    $firstPdf = UploadedFile::fake()->create('surat-pertama.pdf', 256, 'application/pdf');
    $this->actingAs($staff)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $firstPdf,
    ]);

    $firstPath = $appointment->fresh()->assignmentLetter->file_path;

    $secondPdf = UploadedFile::fake()->create('surat-kedua.pdf', 512, 'application/pdf');
    $this->actingAs($staff)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $secondPdf,
    ]);

    $appointment->refresh();
    expect($appointment->assignmentLetter->file_name)->toBe('surat-kedua.pdf');

    // Old file physically deleted, new file exists
    Storage::disk('assignment-letters')->assertMissing($firstPath);
    Storage::disk('assignment-letters')->assertExists($appointment->assignmentLetter->file_path);
});

test('staff can delete an assignment letter', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);
    [$appointment] = letterSetup();

    $pdf = UploadedFile::fake()->create('surat-tugas.pdf', 256, 'application/pdf');
    $this->actingAs($staff)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $pdf,
    ]);

    $filePath = $appointment->fresh()->assignmentLetter->file_path;

    $response = $this->actingAs($staff)->delete(route('appointments.letter.delete', $appointment));

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $appointment->refresh();
    expect($appointment->assignmentLetter)->toBeNull();
    Storage::disk('assignment-letters')->assertMissing($filePath);
});

test('unauthenticated users cannot upload letters', function () {
    [$appointment] = letterSetup();
    $pdf = UploadedFile::fake()->create('surat.pdf', 256, 'application/pdf');

    $response = $this->post(route('appointments.letter.upload', $appointment), [
        'letter' => $pdf,
    ]);

    $response->assertRedirect(route('login'));
});

test('management cannot upload or delete letters', function () {
    $management = User::factory()->create();
    $management->assignRole(RoleName::MANAGEMENT->value);
    [$appointment] = letterSetup();

    $pdf = UploadedFile::fake()->create('surat.pdf', 256, 'application/pdf');

    $this->actingAs($management)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $pdf,
    ])->assertForbidden();

    $this->actingAs($management)->delete(route('appointments.letter.delete', $appointment))
        ->assertForbidden();
});
