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
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $rbacService = app(RbacService::class);
    $rbacService->syncRolesAndPermissions();
});

test('unauthenticated users cannot access visitors list', function () {
    $response = $this->get(route('visitors.index'));

    $response->assertRedirect(route('login'));
});

test('administrator can view visitors list with search', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    Visitor::factory()->create(['name' => 'Budi Santoso', 'phone' => '081234567890']);
    Visitor::factory()->create(['name' => 'Siti Aminah', 'phone' => '082345678901']);

    $response = $this->actingAs($admin)->get(route('visitors.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('visitors/index')
        ->has('visitors.data', 2)
        ->where('can.create', true)
        ->where('can.update', true)
        ->where('can.delete', true),
    );

    $searchResponse = $this->actingAs($admin)->get(route('visitors.index', ['search' => 'Budi']));
    $searchResponse->assertOk();
    $searchResponse->assertInertia(fn (Assert $page) => $page
        ->component('visitors/index')
        ->has('visitors.data', 1),
    );

    // Search by identification number remains supported
    $idSearch = $this->actingAs($admin)->get(route('visitors.index', ['search' => '081234567890']));
    $idSearch->assertOk();
    $idSearch->assertInertia(fn (Assert $page) => $page
        ->component('visitors/index')
        ->has('visitors.data', 1),
    );
});

test('front office can view and create visitors', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    Visitor::factory()->create(['name' => 'Test Visitor', 'phone' => '08111111111']);

    $listResponse = $this->actingAs($frontOffice)->get(route('visitors.index'));
    $listResponse->assertOk();
    $listResponse->assertInertia(fn (Assert $page) => $page
        ->component('visitors/index')
        ->where('can.create', true)
        ->where('can.update', true)
        ->where('can.delete', false),
    );
});

test('staff cannot access the global visitor directory or create visitors', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    Visitor::factory()->create();

    $this->actingAs($staff)->get(route('visitors.index'))->assertForbidden();
    $this->actingAs($staff)->get(route('visitors.create'))->assertForbidden();
});

test('registered visitors cannot access visitors master data', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::REGISTERED_VISITOR->value);

    $this->actingAs($user)->get(route('visitors.index'))->assertForbidden();
});

test('front office can create a visitor with valid data', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $response = $this->actingAs($frontOffice)->post(route('visitors.store'), [
        'name' => 'Budi Santoso',
        'gender' => 'L',
        'phone' => '081234567890',
        'email' => 'budi@example.com',
        'address' => 'Jl. Merdeka No. 1',
        'identification_type' => 'NIK',
        'identification_number' => '3273012345678901',
        'is_active' => true,
    ]);

    $visitor = Visitor::query()->where('email', 'budi@example.com')->firstOrFail();
    $response->assertRedirect(route('visitors.show', $visitor));
    $response->assertSessionHas('success');

    $this->assertDatabaseHas('visitors', [
        'name' => 'Budi Santoso',
        'gender' => 'L',
        'phone' => '081234567890',
        'address' => 'Jl. Merdeka No. 1',
        'identification_type' => 'NIK',
        'identification_number' => '3273012345678901',
        'is_active' => true,
    ]);
});

test('existing normalized email reuses visitor without changing profile or history', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);
    $visitor = Visitor::factory()->create([
        'name' => 'Farhan',
        'email' => 'farhan@email.com',
        'phone' => '08111111111',
        'institution_name' => 'Ditdaya',
    ]);
    $visit = Visit::factory()->create(['visitor_id' => $visitor->id]);
    $appointment = Appointment::factory()->create(['visitor_id' => $visitor->id]);
    $feedback = Feedback::factory()->create(['visit_id' => $visit->id]);

    foreach ([' Farhan@Email.com ', 'farhan@email.com'] as $email) {
        $this->actingAs($frontOffice)->post(route('visitors.store'), [
            'name' => 'Farhan Sultan',
            'phone' => '08999999999',
            'email' => $email,
            'institution_name' => 'Universitas X',
            'visitor_id' => Visitor::factory()->create()->id,
            'user_id' => User::factory()->create()->id,
        ])->assertRedirect(route('visitors.show', $visitor))
            ->assertSessionHas('success', 'Pengunjung sudah terdaftar. Data dengan email ini sudah tersedia.');
    }

    expect(Visitor::query()->whereRaw('LOWER(TRIM(email)) = ?', ['farhan@email.com'])->count())->toBe(1)
        ->and($visitor->fresh()->name)->toBe('Farhan')
        ->and($visitor->phone)->toBe('08111111111')
        ->and($visitor->institution_name)->toBe('Ditdaya')
        ->and($visit->fresh()->visitor_id)->toBe($visitor->id)
        ->and($appointment->fresh()->visitor_id)->toBe($visitor->id)
        ->and($feedback->fresh()->visit_id)->toBe($visit->id);
});

test('email is required and normalized for new visitors', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $this->actingAs($frontOffice)->post(route('visitors.store'), [
        'name' => 'Tanpa Email',
        'phone' => '081234567891',
        'email' => ' ',
    ])->assertSessionHasErrors('email');

    $this->actingAs($frontOffice)->post(route('visitors.store'), [
        'name' => 'Dengan Email',
        'phone' => '081234567892',
        'email' => ' Farhan@Example.COM ',
    ])->assertSessionHasNoErrors();

    expect(Visitor::query()->sole()->email)->toBe('farhan@example.com');
});

test('identification number must be unique when provided', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    Visitor::factory()->create([
        'identification_number' => '3273012345678901',
    ]);

    $response = $this->actingAs($frontOffice)->post(route('visitors.store'), [
        'name' => 'Another Person',
        'phone' => '08999999999',
        'identification_type' => 'NIK',
        'identification_number' => '3273012345678901',
    ]);

    $response->assertSessionHasErrors('identification_number');
});

test('phone is required and validated', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $response = $this->actingAs($frontOffice)->post(route('visitors.store'), [
        'name' => 'No Phone',
        'phone' => '',
    ]);

    $response->assertSessionHasErrors('phone');
});

test('front office can update a visitor', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $visitor = Visitor::factory()->create([
        'name' => 'Old Name',
        'gender' => 'P',
        'phone' => '08111111111',
        'address' => 'Jl. Lama',
        'is_active' => true,
    ]);

    $response = $this->actingAs($frontOffice)->put(route('visitors.update', $visitor), [
        'name' => 'New Name',
        'gender' => 'L',
        'phone' => '08222222222',
        'email' => 'new@example.com',
        'address' => 'Jl. Baru',
        'identification_type' => 'NUPTK',
        'identification_number' => '9876543210987654',
        'is_active' => false,
    ]);

    $response->assertRedirect(route('visitors.index'));
    $response->assertSessionHas('success');

    $visitor->refresh();
    expect($visitor->name)->toBe('New Name');
    expect($visitor->gender)->toBe('L');
    expect($visitor->phone)->toBe('08222222222');
    expect($visitor->address)->toBe('Jl. Baru');
    expect($visitor->identification_type)->toBe('NUPTK');
    expect($visitor->identification_number)->toBe('9876543210987654');
    expect($visitor->is_active)->toBeFalse();
});

test('administrator can soft delete a visitor', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $visitor = Visitor::factory()->create();

    $response = $this->actingAs($admin)->delete(route('visitors.destroy', $visitor));

    $response->assertRedirect(route('visitors.index'));
    $response->assertSessionHas('success');

    $this->assertSoftDeleted('visitors', ['id' => $visitor->id]);
});

test('partial user relation query does not trigger MissingAttributeException and respects precedence', function () {
    $user = User::factory()->create([
        'name' => 'User Account Name',
        'email' => 'user-account@example.com',
    ]);

    $visitorWithExplicitName = Visitor::factory()->create([
        'user_id' => $user->id,
        'name' => 'Visitor Explicit Name',
        'email' => 'visitor-explicit@example.com',
    ]);

    $visitorPartialEmailOnly = Visitor::query()
        ->with('user:id,email')
        ->findOrFail($visitorWithExplicitName->id);

    expect($visitorPartialEmailOnly->name)->toBe('Visitor Explicit Name')
        ->and($visitorPartialEmailOnly->contact_email)->toBe('visitor-explicit@example.com');

    $visitorWithoutName = Visitor::query()->findOrFail($visitorWithExplicitName->id);
    $visitorWithoutName->setAttribute('name', null);
    $visitorWithoutName->setAttribute('email', null);
    $visitorWithoutName->setRelation('user', $user);

    expect($visitorWithoutName->name)->toBe('User Account Name')
        ->and($visitorWithoutName->contact_email)->toBe('user-account@example.com');

    $partialUser = new User;
    $partialUser->setRawAttributes(['id' => $user->id, 'email' => 'user-partial@example.com']);
    $visitorWithoutName->setRelation('user', $partialUser);

    expect($visitorWithoutName->name)->toBeNull()
        ->and($visitorWithoutName->contact_email)->toBe('user-partial@example.com');
});

test('visitor detail page shows user relation when present', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $user = User::factory()->create(['name' => 'Auth User', 'email' => 'auth@example.com']);
    $visitor = Visitor::factory()->create([
        'user_id' => $user->id,
        'name' => 'Linked Visitor',
    ]);

    $response = $this->actingAs($frontOffice)->get(route('visitors.show', $visitor));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('visitors/show')
        ->has('visitor.user')
        ->where('visitor.user.name', 'Auth User'),
    );
});

test('visitor with historical appointments cannot be deleted', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $visitor = Visitor::factory()->create();
    Appointment::factory()->create(['visitor_id' => $visitor->id]);

    $response = $this->actingAs($admin)->delete(route('visitors.destroy', $visitor));

    $response->assertRedirect();
    $response->assertSessionHas('error');

    $this->assertDatabaseHas('visitors', ['id' => $visitor->id, 'deleted_at' => null]);
    $this->assertDatabaseHas('appointments', ['visitor_id' => $visitor->id]);
});

test('visitor with historical visits cannot be deleted', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $visitor = Visitor::factory()->create();
    Visit::factory()->create(['visitor_id' => $visitor->id]);

    $response = $this->actingAs($admin)->delete(route('visitors.destroy', $visitor));

    $response->assertRedirect();
    $response->assertSessionHas('error');

    $this->assertDatabaseHas('visitors', ['id' => $visitor->id, 'deleted_at' => null]);
    $this->assertDatabaseHas('visits', ['visitor_id' => $visitor->id]);
});

test('valid identification types are accepted', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    foreach (['NIK' => '1000000000000001', 'NUPTK' => '2000000000000001'] as $type => $number) {
        $response = $this->actingAs($frontOffice)->post(route('visitors.store'), [
            'name' => "Test User $type",
            'phone' => '081234567890',
            'email' => strtolower($type).'@example.com',
            'identification_type' => $type,
            'identification_number' => $number,
        ]);
        $response->assertSessionHasNoErrors();
    }
});

test('staff does not receive identity fields or the identity section', function () {
    $user = User::factory()->create();
    $user->assignRole(RoleName::STAFF->value);
    $staff = Staff::factory()->create(['user_id' => $user->id]);
    $service = Service::factory()->create();

    $visitor = Visitor::factory()->create([
        'name' => 'Staff View',
        'identification_type' => 'NIK',
        'identification_number' => '3273012345678901',
    ]);

    Appointment::factory()->create([
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
    ]);

    $detail = $this->actingAs($user)->get(route('visitors.show', $visitor));
    $detail->assertOk();
    $detail->assertInertia(fn (Assert $page) => $page
        ->component('visitors/show')
        ->where('can.viewIdentity', false)
        ->where('visitor.name', 'Staff View')
        ->missing('visitor.user_id')
        ->missing('visitor.identification_type')
        ->missing('visitor.identification_number'));
});

test('administrator retains identity section and identity fields', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);

    $visitor = Visitor::factory()->create([
        'name' => 'Admin View',
        'identification_type' => 'NUPTK',
        'identification_number' => '9876543210987654',
    ]);

    $detail = $this->actingAs($admin)->get(route('visitors.show', $visitor));
    $detail->assertOk();
    $detail->assertInertia(fn (Assert $page) => $page
        ->component('visitors/show')
        ->where('can.viewIdentity', true)
        ->where('visitor.identification_type', 'NUPTK')
        ->where('visitor.identification_number', '9876543210987654'));

    $list = $this->actingAs($admin)->get(route('visitors.index'));
    $list->assertInertia(fn (Assert $page) => $page->where('can.viewIdentity', true));
});

test('front office retains identity fields in the detail payload', function () {
    $fo = User::factory()->create();
    $fo->assignRole(RoleName::FRONT_OFFICE->value);

    $visitor = Visitor::factory()->create([
        'identification_type' => 'NIK',
        'identification_number' => '3273012345678902',
    ]);

    $detail = $this->actingAs($fo)->get(route('visitors.show', $visitor));
    $detail->assertOk();
    $detail->assertInertia(fn (Assert $page) => $page
        ->where('can.viewIdentity', true)
        ->where('visitor.identification_type', 'NIK')
        ->where('visitor.identification_number', '3273012345678902'));
});

test('staff cannot search the global visitor directory', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    Visitor::factory()->create([
        'name' => 'Cari Saya',
        'identification_type' => 'NIK',
        'identification_number' => '3273012345678904',
        'phone' => '08129999999',
    ]);

    $response = $this->actingAs($staff)->get(route('visitors.index', ['search' => '08129999999']));
    $response->assertForbidden();
});

test('invalid identification types are rejected', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $invalidTypes = ['KTP', 'NIDN', 'Paspor', 'SIM'];

    foreach ($invalidTypes as $type) {
        $response = $this->actingAs($frontOffice)->post(route('visitors.store'), [
            'name' => 'Test User',
            'phone' => '081234567890',
            'identification_type' => $type,
            'identification_number' => '0000000000000001',
        ]);

        $response->assertSessionHasErrors('identification_type');
    }
});

// ── Identity number: exactly 16 numeric digits ──

test('identity number must be exactly 16 digits', function () {
    $frontOffice = User::factory()->create();
    $frontOffice->assignRole(RoleName::FRONT_OFFICE->value);

    $invalid = [
        // too short
        '123456789012345',
        // too long
        '12345678901234567',
        // alphanumeric (string rule)
        '12345678901234AB',
        // letters only (string rule)
        'ABCDEFGHIJKLMNOP',
    ];

    foreach ($invalid as $number) {
        $response = $this->actingAs($frontOffice)->post(route('visitors.store'), [
            'name' => 'Test User',
            'phone' => '081234567890',
            'email' => md5($number).'@example.com',
            'identification_type' => 'NIK',
            'identification_number' => $number,
        ]);

        $response->assertSessionHasErrors('identification_number');
    }

    $valid = ['1234567890123456', '0000000000000001'];

    foreach ($valid as $index => $number) {
        $response = $this->actingAs($frontOffice)->post(route('visitors.store'), [
            'name' => "Test User $index",
            'phone' => '081234567890',
            'email' => "valid{$index}@example.com",
            'identification_type' => $index % 2 === 0 ? 'NIK' : 'NUPTK',
            'identification_number' => $number,
        ]);

        $response->assertSessionHasNoErrors('identification_number');
    }
});
