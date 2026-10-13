<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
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

/** Create an authorized user for managing assignment letters. */
function letterAuthorizedUser(): User
{
    $user = User::factory()->create();
    $user->assignRole(RoleName::ADMINISTRATOR->value);

    return $user;
}

test('authorized user can upload a PDF assignment letter to an appointment', function () {
    [$appointment, $staff] = letterSetup();
    $user = letterAuthorizedUser();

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
    $user = letterAuthorizedUser();

    $image = UploadedFile::fake()->image('foto.png');

    $response = $this->actingAs($user)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $image,
    ]);

    $response->assertSessionHasErrors('letter');
});

test('uploading a new letter replaces the existing one', function () {
    [$appointment, $staff] = letterSetup();
    $user = letterAuthorizedUser();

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

test('authorized user can delete an assignment letter', function () {
    [$appointment, $staff] = letterSetup();
    $user = letterAuthorizedUser();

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

test('appointment preview is inline while download stays attachment for same document', function () {
    [$appointment] = letterSetup();
    $user = letterAuthorizedUser();
    Storage::disk('assignment-letters')->put('same-letter.pdf', 'same-pdf-content');
    $appointment->assignmentLetter()->create([
        'file_path' => 'same-letter.pdf',
        'file_name' => 'same-letter.pdf',
        'file_size' => 16,
    ]);

    $preview = $this->actingAs($user)->get(route('appointments.letter.preview', $appointment));
    $download = $this->actingAs($user)->get(route('appointments.letter.download', $appointment));

    $preview->assertOk()->assertHeader('content-type', 'application/pdf');
    $download->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($preview->headers->get('content-disposition'))->toStartWith('inline;')
        ->and($download->headers->get('content-disposition'))->toStartWith('attachment;')
        ->and($preview->streamedContent())->toBe($download->streamedContent());
});

test('appointment preview uses view authorization and blocks identifier manipulation', function () {
    [$ownAppointment] = letterSetup();
    [$otherAppointment] = letterSetup();
    $visitorUser = User::factory()->create();
    $visitorUser->assignRole(RoleName::REGISTERED_VISITOR->value);
    $ownAppointment->visitor()->update(['user_id' => $visitorUser->id]);

    foreach ([$ownAppointment, $otherAppointment] as $index => $appointment) {
        $path = "appointment-{$index}.pdf";
        Storage::disk('assignment-letters')->put($path, "content-{$index}");
        $appointment->assignmentLetter()->create([
            'file_path' => $path,
            'file_name' => $path,
            'file_size' => 9,
        ]);
    }

    $this->actingAs($visitorUser)->get(route('appointments.letter.preview', $ownAppointment))->assertOk();
    $this->actingAs($visitorUser)->get(route('appointments.letter.preview', $otherAppointment))->assertForbidden();
});

test('unauthenticated users cannot upload letters', function () {
    [$appointment] = letterSetup();
    $pdf = UploadedFile::fake()->create('surat.pdf', 256, 'application/pdf');

    $response = $this->post(route('appointments.letter.upload', $appointment), [
        'letter' => $pdf,
    ]);

    $response->assertRedirect(route('login'));
});

test('staff portal user cannot upload or delete appointment letter', function () {
    [$appointment, $staff] = letterSetup();
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);

    $pdf = UploadedFile::fake()->create('surat-tugas.pdf', 256, 'application/pdf');
    $this->actingAs($user)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $pdf,
    ])->assertForbidden();

    $this->actingAs($user)->delete(route('appointments.letter.delete', $appointment))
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

// ── Visit Assignment Letter Tests ──

test('front office can download visit assignment letter', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ]);

    Storage::disk('assignment-letters')->put('surat-kunjungan.pdf', 'konten-pdf-surat');
    $visit->assignmentLetter()->create([
        'file_path' => 'surat-kunjungan.pdf',
        'file_name' => 'surat-kunjungan.pdf',
        'file_size' => 1024,
    ]);

    $response = $this->actingAs($fo)->get(route('visits.letter.download', $visit));

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('surat-kunjungan.pdf');
});

test('administrator can download visit assignment letter', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ]);

    Storage::disk('assignment-letters')->put('surat-admin.pdf', 'konten-admin');
    $visit->assignmentLetter()->create([
        'file_path' => 'surat-admin.pdf',
        'file_name' => 'surat-admin.pdf',
        'file_size' => 512,
    ]);

    $response = $this->actingAs($admin)->get(route('visits.letter.download', $visit));

    $response->assertOk();
});

test('assigned staff can download visit assignment letter', function () {
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $staffUser = User::factory()->create();
    $staffUser->assignRole(RoleName::STAFF->value);
    $staff->update(['user_id' => $staffUser->id]);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ]);

    Storage::disk('assignment-letters')->put('surat-staff.pdf', 'konten-staff');
    $visit->assignmentLetter()->create([
        'file_path' => 'surat-staff.pdf',
        'file_name' => 'surat-staff.pdf',
        'file_size' => 512,
    ]);

    $response = $this->actingAs($staffUser)->get(route('visits.letter.download', $visit));

    $response->assertOk();
});

test('unassigned staff cannot download visit assignment letter', function () {
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $otherStaff = Staff::factory()->create(['is_active' => true]);
    $otherStaffUser = User::factory()->create();
    $otherStaffUser->assignRole(RoleName::STAFF->value);
    $otherStaff->update(['user_id' => $otherStaffUser->id]);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ]);

    Storage::disk('assignment-letters')->put('surat-rahasia.pdf', 'konten-rahasia');
    $visit->assignmentLetter()->create([
        'file_path' => 'surat-rahasia.pdf',
        'file_name' => 'surat-rahasia.pdf',
        'file_size' => 512,
    ]);

    $this->actingAs($otherStaffUser)->get(route('visits.letter.download', $visit))->assertForbidden();
});

test('visit preview is inline and uses same authorization as download', function () {
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $assignedStaff = Staff::factory()->create(['is_active' => true]);
    $assignedUser = User::factory()->create();
    $assignedUser->assignRole(RoleName::STAFF->value);
    $assignedStaff->update(['user_id' => $assignedUser->id]);
    $otherStaff = Staff::factory()->create(['is_active' => true]);
    $otherUser = User::factory()->create();
    $otherUser->assignRole(RoleName::STAFF->value);
    $otherStaff->update(['user_id' => $otherUser->id]);
    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $assignedStaff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ]);
    Storage::disk('assignment-letters')->put('visit-preview.pdf', 'visit-pdf');
    $visit->assignmentLetter()->create([
        'file_path' => 'visit-preview.pdf',
        'file_name' => 'visit-preview.pdf',
        'file_size' => 9,
    ]);

    $preview = $this->actingAs($assignedUser)->get(route('visits.letter.preview', $visit));
    $preview->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($preview->headers->get('content-disposition'))->toStartWith('inline;');
    $this->actingAs($otherUser)->get(route('visits.letter.preview', $visit))->assertForbidden();
});

test('unauthenticated user cannot download visit assignment letter', function () {
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ]);

    $this->get(route('visits.letter.download', $visit))->assertRedirect(route('login'));
});

test('download visit letter returns error redirect if letter does not exist', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ]);

    $response = $this->actingAs($fo)->get(route('visits.letter.download', $visit));

    $response->assertRedirect();
    $response->assertSessionHas('error', 'Surat tugas tidak ditemukan.');
});

test('download visit letter returns error redirect if physical file missing from storage', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ]);

    $visit->assignmentLetter()->create([
        'file_path' => 'file-hilang.pdf',
        'file_name' => 'file-hilang.pdf',
        'file_size' => 512,
    ]);

    $response = $this->actingAs($fo)->get(route('visits.letter.download', $visit));

    $response->assertRedirect();
    $response->assertSessionHas('error', 'File surat tugas tidak ditemukan.');
});

test('registered visitor cannot download visit assignment letter', function () {
    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR->value);

    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ]);

    Storage::disk('assignment-letters')->put('surat-visit.pdf', 'konten');
    $visit->assignmentLetter()->create([
        'file_path' => 'surat-visit.pdf',
        'file_name' => 'surat-visit.pdf',
        'file_size' => 512,
    ]);

    $this->actingAs($rv)->get(route('visits.letter.download', $visit))->assertForbidden();
});

test('authorized user can upload a PDF assignment letter to a visit', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ]);

    $pdf = UploadedFile::fake()->create('surat-visit-upload.pdf', 512, 'application/pdf');

    $response = $this->actingAs($admin)->post(route('visits.letter.upload', $visit), [
        'letter' => $pdf,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $visit->refresh();
    expect($visit->assignmentLetter)->not->toBeNull();
    expect($visit->assignmentLetter->file_name)->toBe('surat-visit-upload.pdf');
    Storage::disk('assignment-letters')->assertExists($visit->assignmentLetter->file_path);
});

test('authorized user can delete a visit assignment letter', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);

    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ]);

    $pdf = UploadedFile::fake()->create('surat-visit-hapus.pdf', 256, 'application/pdf');
    $this->actingAs($admin)->post(route('visits.letter.upload', $visit), [
        'letter' => $pdf,
    ]);

    $filePath = $visit->fresh()->assignmentLetter->file_path;

    $response = $this->actingAs($admin)->delete(route('visits.letter.delete', $visit));

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $visit->refresh();
    expect($visit->assignmentLetter)->toBeNull();
    Storage::disk('assignment-letters')->assertMissing($filePath);
});

test('front office can upload initial assignment letter to appointment and visit with audit log', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    [$appointment] = letterSetup();
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ]);

    $appPdf = UploadedFile::fake()->create('surat-fo-app.pdf', 300, 'application/pdf');
    $visitPdf = UploadedFile::fake()->create('surat-fo-visit.pdf', 400, 'application/pdf');

    $this->actingAs($fo)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $appPdf,
    ])->assertRedirect()->assertSessionHas('success');

    $this->actingAs($fo)->post(route('visits.letter.upload', $visit), [
        'letter' => $visitPdf,
    ])->assertRedirect()->assertSessionHas('success');

    expect($appointment->fresh()->assignmentLetter)->not->toBeNull()
        ->and($appointment->fresh()->assignmentLetter->file_name)->toBe('surat-fo-app.pdf')
        ->and($visit->fresh()->assignmentLetter)->not->toBeNull()
        ->and($visit->fresh()->assignmentLetter->file_name)->toBe('surat-fo-visit.pdf');

    $this->assertDatabaseHas('appointment_logs', [
        'appointment_id' => $appointment->id,
        'actor_id' => $fo->id,
        'remarks' => 'Surat tugas diunggah: surat-fo-app.pdf (300 KB)',
    ]);

    $this->assertDatabaseHas('visit_logs', [
        'visit_id' => $visit->id,
        'actor_id' => $fo->id,
        'remarks' => 'Surat tugas diunggah: surat-fo-visit.pdf (400 KB)',
    ]);
});

test('front office cannot replace existing assignment letter or delete it', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    [$appointment] = letterSetup();
    $visitor = Visitor::factory()->create();
    $service = Service::factory()->create(['is_active' => true]);
    $visit = Visit::factory()->create([
        'visitor_id' => $visitor->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
    ]);

    // Create existing letters
    $existingAppLetter = $appointment->assignmentLetter()->create([
        'file_path' => 'existing-app.pdf',
        'file_name' => 'existing-app.pdf',
        'file_size' => 200,
    ]);
    $existingVisitLetter = $visit->assignmentLetter()->create([
        'file_path' => 'existing-visit.pdf',
        'file_name' => 'existing-visit.pdf',
        'file_size' => 200,
    ]);

    $newPdf = UploadedFile::fake()->create('new-attempt.pdf', 300, 'application/pdf');

    // Attempt replace
    $this->actingAs($fo)->post(route('appointments.letter.upload', $appointment), [
        'letter' => $newPdf,
    ])->assertForbidden();

    $this->actingAs($fo)->post(route('visits.letter.upload', $visit), [
        'letter' => $newPdf,
    ])->assertForbidden();

    // Attempt delete
    $this->actingAs($fo)->delete(route('appointments.letter.delete', $appointment))->assertForbidden();
    $this->actingAs($fo)->delete(route('visits.letter.delete', $visit))->assertForbidden();

    expect($appointment->fresh()->assignmentLetter->id)->toBe($existingAppLetter->id)
        ->and($visit->fresh()->assignmentLetter->id)->toBe($existingVisitLetter->id);
});
