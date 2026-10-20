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
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

test('registered visitor can complete their profile', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create([
        'user_id' => $user->id,
        'gender' => null,
        'identification_type' => null,
        'identification_number' => null,
        'institution_name' => null,
        'address' => null,
    ]);

    expect($visitor->isProfileComplete())->toBeFalse();

    $response = $this->actingAs($user)->patch(route('profile.visitor.update'), [
        'email' => $user->email,
        'gender' => 'L',
        'phone' => '081234567890',
        'identification_type' => 'NIK',
        'identification_number' => '3273011234560001',
        'institution_name' => 'Universitas Gunadarma',
        'address' => 'Depok',
    ]);

    $response->assertRedirect(route('profile.edit'));

    $visitor->refresh();
    expect($visitor->isProfileComplete())->toBeTrue();
    expect($visitor->institution_name)->toBe('Universitas Gunadarma');
    expect($visitor->address)->toBe('Depok');
});

test('registered visitor profile rejects missing address', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create([
        'user_id' => $user->id,
        'address' => null,
    ]);

    $response = $this->actingAs($user)->patch(route('profile.visitor.update'), [
        'email' => $user->email,
        'gender' => 'L',
        'phone' => '081234567890',
        'identification_type' => 'NIK',
        'identification_number' => '3273011234560001',
        'institution_name' => 'Universitas Gunadarma',
        'address' => '',
    ]);

    $response->assertSessionHasErrors([
        'address' => 'Alamat tinggal wajib diisi.',
    ]);

    $visitor->refresh();
    expect($visitor->isProfileComplete())->toBeFalse();
});

test('complete profile allows dashboard access', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->get(route('dashboard'))->assertOk();
});

test('incomplete profile redirects from dashboard', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create([
        'user_id' => $user->id,
        'gender' => null,
        'identification_type' => null,
        'identification_number' => null,
        'institution_name' => null,
        'address' => null,
    ]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('error', 'Lengkapi data diri Anda terlebih dahulu.');
});

test('incomplete profile missing only address redirects from dashboard', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create([
        'user_id' => $user->id,
        'gender' => 'L',
        'identification_type' => 'NIK',
        'identification_number' => '3273011234560001',
        'institution_name' => 'Universitas Gunadarma',
        'address' => null,
    ]);

    expect($visitor->isProfileComplete())->toBeFalse();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('error', 'Lengkapi data diri Anda terlebih dahulu.');
});

test('incomplete profile cannot create appointment', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create([
        'user_id' => $user->id,
        'gender' => null,
        'identification_type' => null,
        'identification_number' => null,
        'institution_name' => null,
        'address' => null,
    ]);
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $response = $this->actingAs($user)->post(route('appointments.store'), [
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->next('Wednesday')->setTime(10, 0)->format('Y-m-d\TH:i'),
    ]);

    $response->assertSessionHasErrors('visitor_id');
});

test('incomplete profile cannot access appointment form', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create([
        'user_id' => $user->id,
        'gender' => null,
        'identification_type' => null,
        'identification_number' => null,
        'institution_name' => null,
        'address' => null,
    ]);

    $this->actingAs($user)->get(route('appointments.visitor.create'))
        ->assertRedirect(route('profile.edit'));
});

test('arbitrary visitor_id cannot be injected for registered visitor', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create(['user_id' => $user->id]);

    // Another visitor the attacker should not be able to target
    $otherVisitor = Visitor::factory()->create();

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);

    $response = $this->actingAs($user)->post(route('appointments.store'), [
        'visitor_id' => $otherVisitor->id, // attempt injection
        'service_id' => $service->id,
        'scheduled_at' => now()->next('Wednesday')->setTime(10, 0)->format('Y-m-d\TH:i'),
        'letter' => UploadedFile::fake()->create('surat-tugas.pdf', 512, 'application/pdf'),
    ]);

    $response->assertRedirect();

    // Appointment must belong to the authenticated user's own visitor
    $appointment = Appointment::first();
    expect($appointment)->not->toBeNull();
    expect($appointment->visitor_id)->toBe($visitor->id);
    expect($appointment->visitor_id)->not->toBe($otherVisitor->id);
});

test('registered visitor profile accepts NIK', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->patch(route('profile.visitor.update'), [
        'email' => $user->email,
        'gender' => 'P',
        'phone' => '081234567890',
        'identification_type' => 'NIK',
        'identification_number' => '3273011234560002',
        'institution_name' => 'Universitas Indonesia',
        'address' => 'Jl. Salemba Raya No. 4, Jakarta Pusat',
    ])->assertRedirect(route('profile.edit'));
});

test('registered visitor profile accepts NUPTK', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->patch(route('profile.visitor.update'), [
        'email' => $user->email,
        'gender' => 'L',
        'phone' => '081234567890',
        'identification_type' => 'NUPTK',
        'identification_number' => '0123456789012345',
        'institution_name' => 'SMA Negeri 1 Depok',
        'address' => 'Jl. Margonda No. 1, Depok',
    ])->assertRedirect(route('profile.edit'));
});

test('registered visitor profile rejects KTP, NIDN, and Paspor', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    Visitor::factory()->create(['user_id' => $user->id]);

    foreach (['KTP', 'NIDN', 'Paspor'] as $type) {
        $this->actingAs($user)->patch(route('profile.visitor.update'), [
            'email' => $user->email,
            'gender' => 'L',
            'phone' => '081234567890',
            'identification_type' => $type,
            'identification_number' => 'ID-'.uniqid(),
            'institution_name' => 'Instansi',
            'address' => 'Alamat Lengkap',
        ])->assertSessionHasErrors('identification_type');
    }
});

test('profile update ignores arbitrary visitor_id and only modifies own visitor', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create([
        'user_id' => $user->id,
        'institution_name' => 'Asal Instansi',
        'address' => 'Alamat Asal',
    ]);

    // Another visitor the attacker should not be able to modify
    $otherVisitor = Visitor::factory()->create(['institution_name' => 'Instansi Lain']);

    $this->actingAs($user)->patch(route('profile.visitor.update'), [
        'email' => $user->email,
        'visitor_id' => $otherVisitor->id, // attempt injection — must be ignored
        'gender' => 'L',
        'phone' => '081234567890',
        'identification_type' => 'NIK',
        'identification_number' => '3273011234560004',
        'institution_name' => 'Instansi Baru',
        'address' => 'Alamat Baru',
    ])->assertRedirect(route('profile.edit'));

    $visitor->refresh();
    $otherVisitor->refresh();

    expect($visitor->institution_name)->toBe('Instansi Baru');
    expect($visitor->address)->toBe('Alamat Baru');
    expect($otherVisitor->institution_name)->toBe('Instansi Lain');
});

test('non-visitor roles cannot update visitor profile', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $this->actingAs($admin)->patch(route('profile.visitor.update'), [
        'email' => $admin->email,
        'gender' => 'L',
        'phone' => '081234567890',
        'identification_type' => 'NIK',
        'identification_number' => '3273011234560003',
        'institution_name' => 'Instansi',
        'address' => 'Alamat',
    ])->assertForbidden();
});

test('unlinked registered visitor is denied everywhere, never global', function () {
    $rv = User::factory()->create();
    $rv->assignRole(RoleName::REGISTERED_VISITOR->value);

    // No Visitor record linked to $rv.

    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service->id);
    $otherVisitor = Visitor::factory()->create();

    // Appointment detail is denied.
    $appointment = Appointment::factory()->create([
        'visitor_id' => $otherVisitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->next('Wednesday')->setTime(10, 0),
    ]);
    $this->actingAs($rv)->get(route('appointments.show', $appointment))->assertForbidden();

    // Feedback detail is denied.
    $visit = Visit::factory()->create([
        'visitor_id' => $otherVisitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_status' => 'Completed',
    ]);
    $feedback = Feedback::factory()->create([
        'visit_id' => $visit->id,
        'rating' => 5,
        'submitted_at' => now(),
    ]);
    $this->actingAs($rv)->get(route('visitor.feedback.show', $feedback))->assertForbidden();

    // Appointment creation cannot target another visitor.
    $this->actingAs($rv)->post(route('appointments.store'), [
        'visitor_id' => $otherVisitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'scheduled_at' => now()->next('Wednesday')->setTime(10, 0)->format('Y-m-d\TH:i'),
    ])->assertForbidden();

    // Appointment index is denied (never the global list).
    $this->actingAs($rv)->get(route('appointments.index'))->assertForbidden();

    // Feedback index is denied (never the global list).
    $this->actingAs($rv)->get(route('feedback.redirect'))->assertRedirect(route('service-monitoring.index'));

    // Feedback creation is denied (service-level ownership rejection, same
    // mechanism as the cross-visitor case in FeedbackTest).
    $this->actingAs($rv)->post(route('feedback.store', $visit), ['rating' => 5])
        ->assertRedirect()
        ->assertSessionHas('error');

    // Dashboard is denied (never the global operational dashboard).
    $this->actingAs($rv)->get(route('dashboard'))->assertForbidden();
});

test('role-less authenticated user cannot access the global dashboard', function () {
    $user = User::factory()->create(); // no role

    $this->actingAs($user)->get(route('dashboard'))->assertForbidden();
});

test('onboarding profile page provides institutions prop and supports search and creation for registered visitor', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);
    $visitor = Visitor::factory()->create([
        'user_id' => $user->id,
        'email' => $user->email,
        'gender' => null,
        'identification_type' => null,
        'identification_number' => null,
        'institution_name' => null,
        'address' => null,
    ]);

    // 1. Onboarding edit page provides institutions prop
    $response = $this->actingAs($user)->get(route('profile.edit'));
    $response->assertOk();
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('settings/profile-visitor')
        ->has('institutions')
    );

    // 2. Search institutions via same guestbook endpoint
    $searchResponse = $this->actingAs($user)->getJson(route('guestbook.institutions.index', ['q' => 'Universitas']));
    $searchResponse->assertOk();
    expect($searchResponse->json())->toBeArray();

    // 3. Create new institution via same guestbook endpoint
    $createInstResponse = $this->actingAs($user)->postJson(route('guestbook.institutions.store'), [
        'name' => 'Institut Teknologi Onboarding',
    ]);
    $createInstResponse->assertCreated();
    expect($createInstResponse->json('name'))->toBe('Institut Teknologi Onboarding');

    // 4. Update profile with newly added institution
    $updateResponse = $this->actingAs($user)->patch(route('profile.visitor.update'), [
        'email' => $user->email,
        'gender' => 'L',
        'phone' => '081234567890',
        'identification_type' => 'NIK',
        'identification_number' => '3273011234560002',
        'institution_name' => 'Institut Teknologi Onboarding',
        'address' => 'Jl. Kampus No. 1',
    ]);
    $updateResponse->assertRedirect(route('profile.edit'));

    $visitor->refresh();
    $user->refresh();
    expect($visitor->isProfileComplete())->toBeTrue();
    expect($visitor->institution_name)->toBe('Institut Teknologi Onboarding');

    // 5. Subsequent dashboard access is permitted without redirect
    $this->actingAs($user)->get(route('dashboard'))->assertOk();
});

test('public guestbook instansi search and store remain identical and functional', function () {
    $searchResponse = $this->getJson(route('guestbook.institutions.index', ['q' => 'Kementerian']));
    $searchResponse->assertOk();
    expect($searchResponse->json())->toBeArray();

    $storeResponse = $this->postJson(route('guestbook.institutions.store'), [
        'name' => 'Kementerian Pendidikan Walk-In',
    ]);
    $storeResponse->assertCreated();
    expect($storeResponse->json('name'))->toBe('Kementerian Pendidikan Walk-In');
});
