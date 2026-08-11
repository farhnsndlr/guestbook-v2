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

    return [$appointment, $staff];
}

/** Create a Staff-role user linked to the given Staff profile. */
function letterStaffUser(Staff $profile): User
{
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $profile->update(['user_id' => $user->id]);

    return $user;
}

test('staff can upload a PDF assignment letter to an appointment', function () {
    [$appointment, $staff] = letterSetup();
    $user = letterStaffUser($staff);

    $pdf = UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf');

    $response = $this->actingAs($user)->post(route('appointments.letter.upload', $appointment), [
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
    [$appointment, $staff] = letterSetup();
    $user = letterStaffUser($staff);

    $image = UploadedFile::fake()->image('foto.png');

    $response = $this->actingAs($user)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $image,
    ]);

    $response->assertSessionHasErrors('letter');
});

test('uploading a new letter replaces the existing one', function () {
    [$appointment, $staff] = letterSetup();
    $user = letterStaffUser($staff);

    $firstPdf = UploadedFile::fake()->create('surat-pertama.pdf', 256, 'application/pdf');
    $this->actingAs($user)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $firstPdf,
    ]);

    $firstPath = $appointment->fresh()->assignmentLetter->file_path;

    $secondPdf = UploadedFile::fake()->create('surat-kedua.pdf', 512, 'application/pdf');
    $this->actingAs($user)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $secondPdf,
    ]);

    $appointment->refresh();
    expect($appointment->assignmentLetter->file_name)->toBe('surat-kedua.pdf');

    // Old file physically deleted, new file exists
    Storage::disk('assignment-letters')->assertMissing($firstPath);
    Storage::disk('assignment-letters')->assertExists($appointment->assignmentLetter->file_path);
});

test('staff can delete an assignment letter', function () {
    [$appointment, $staff] = letterSetup();
    $user = letterStaffUser($staff);

    $pdf = UploadedFile::fake()->create('surat-tugas.pdf', 256, 'application/pdf');
    $this->actingAs($user)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $pdf,
    ]);

    $filePath = $appointment->fresh()->assignmentLetter->file_path;

    $response = $this->actingAs($user)->delete(route('appointments.letter.delete', $appointment));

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

test('staff can upload and delete their own appointment letter', function () {
    [$appointment, $staff] = letterSetup();
    $user = letterStaffUser($staff);

    $pdf = UploadedFile::fake()->create('surat-tugas.pdf', 256, 'application/pdf');
    $this->actingAs($user)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $pdf,
    ])->assertSessionHas('success');

    $appointment->refresh();
    expect($appointment->assignmentLetter)->not->toBeNull();

    $this->actingAs($user)->delete(route('appointments.letter.delete', $appointment))
        ->assertSessionHas('success');
    $appointment->refresh();
    expect($appointment->assignmentLetter)->toBeNull();
});

test('staff cannot upload or delete another staff appointment letter', function () {
    [$appointment, $staff] = letterSetup();

    $staffB = Staff::factory()->create(['is_active' => true]);
    $staffB->services()->attach($appointment->service_id);
    $other = letterStaffUser($staffB);

    $pdf = UploadedFile::fake()->create('surat-tugas.pdf', 256, 'application/pdf');
    $this->actingAs($other)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $pdf,
    ])->assertForbidden();

    $appointment->refresh();
    expect($appointment->assignmentLetter)->toBeNull();

    $this->actingAs($other)->delete(route('appointments.letter.delete', $appointment))
        ->assertForbidden();
});

test('registered visitor owner cannot upload or delete letters but can download', function () {
    [$appointment] = letterSetup();
    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR->value);
    $appointment->visitor()->update(['user_id' => $rv->id]);

    $pdf = UploadedFile::fake()->create('surat-tugas.pdf', 256, 'application/pdf');

    $this->actingAs($rv)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $pdf,
    ])->assertForbidden();

    $appointment->refresh();
    expect($appointment->assignmentLetter)->toBeNull();

    $this->actingAs($rv)->delete(route('appointments.letter.delete', $appointment))
        ->assertForbidden();

    // Download of own letter remains allowed.
    Storage::disk('assignment-letters')->put('rv-surat.pdf', 'pdf-bytes');
    $appointment->assignmentLetter()->create([
        'file_path' => 'rv-surat.pdf',
        'file_name' => 'rv-surat.pdf',
        'file_size' => 9,
    ]);
    $this->actingAs($rv)->get(route('appointments.letter.download', $appointment))->assertOk();
});

test('registered visitor cannot upload or delete another visitors letter', function () {
    [$appointment] = letterSetup();
    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR->value);

    // $appointment belongs to a visitor not linked to $rv.
    $pdf = UploadedFile::fake()->create('surat-tugas.pdf', 256, 'application/pdf');

    $this->actingAs($rv)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $pdf,
    ])->assertForbidden();

    $this->actingAs($rv)->delete(route('appointments.letter.delete', $appointment))
        ->assertForbidden();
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
