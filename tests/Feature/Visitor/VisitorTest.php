<?php

use App\Enums\RoleName;
use App\Models\Appointment;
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

test('management has read-only access to visitors', function () {
    $management = User::factory()->create();
    $management->assignRole(RoleName::MANAGEMENT->value);

    $visitor = Visitor::factory()->create();

    $listResponse = $this->actingAs($management)->get(route('visitors.index'));
    $listResponse->assertOk();
    $listResponse->assertInertia(fn (Assert $page) => $page
        ->component('visitors/index')
        ->where('can.create', false)
        ->where('can.update', false)
        ->where('can.delete', false),
    );

    $this->actingAs($management)->get(route('visitors.create'))->assertForbidden();
    $this->actingAs($management)->get(route('visitors.edit', $visitor))->assertForbidden();
});

test('staff can view visitors but cannot create', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    Visitor::factory()->create();

    $listResponse = $this->actingAs($staff)->get(route('visitors.index'));
    $listResponse->assertOk();
    $listResponse->assertInertia(fn (Assert $page) => $page
        ->component('visitors/index')
        ->where('can.create', false)
        ->where('can.update', false)
        ->where('can.delete', false),
    );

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

    $response->assertRedirect(route('visitors.index'));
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

    $types = ['NIK', 'NUPTK'];

    foreach ($types as $type) {
        $response = $this->actingAs($frontOffice)->post(route('visitors.store'), [
            'name' => 'Test User',
            'phone' => '081234567890',
            'identification_type' => $type,
            'identification_number' => 'ID-'.uniqid(),
        ]);
        $response->assertSessionHasNoErrors();
    }
});

test('staff does not receive identity fields or the identity section', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    $visitor = Visitor::factory()->create([
        'name' => 'Staff View',
        'identification_type' => 'NIK',
        'identification_number' => '3273012345678901',
    ]);

    // Global read-only directory access preserved.
    $list = $this->actingAs($staff)->get(route('visitors.index'));
    $list->assertOk();

    // Index does not render identity columns to Staff.
    $list->assertInertia(fn (Assert $page) => $page
        ->component('visitors/index')
        ->has('visitors.data', 1)
        ->missing('visitors.data.0.identification_type')
        ->missing('visitors.data.0.identification_number')
        ->where('can.viewIdentity', false));

    // Detail opens, but identity section capability is withheld.
    $detail = $this->actingAs($staff)->get(route('visitors.show', $visitor));
    $detail->assertOk();
    $detail->assertInertia(fn (Assert $page) => $page
        ->component('visitors/show')
        ->where('can.viewIdentity', false)
        ->where('visitor.name', 'Staff View'));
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

test('management does not receive identity fields or the identity section', function () {
    $management = User::factory()->create();
    $management->assignRole(RoleName::MANAGEMENT->value);

    $visitor = Visitor::factory()->create([
        'identification_type' => 'NIK',
        'identification_number' => '3273012345678903',
    ]);

    $list = $this->actingAs($management)->get(route('visitors.index'));
    $list->assertOk();
    $list->assertInertia(fn (Assert $page) => $page->where('can.viewIdentity', false));

    $detail = $this->actingAs($management)->get(route('visitors.show', $visitor));
    $detail->assertOk();
    $detail->assertInertia(fn (Assert $page) => $page->where('can.viewIdentity', false));
});

test('staff can search the global visitor directory by identity', function () {
    $staff = User::factory()->create();
    $staff->assignRole(RoleName::STAFF->value);

    Visitor::factory()->create([
        'name' => 'Cari Saya',
        'identification_type' => 'NIK',
        'identification_number' => '3273012345678904',
        'phone' => '08129999999',
    ]);

    $response = $this->actingAs($staff)->get(route('visitors.index', ['search' => '08129999999']));
    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('visitors/index')
        ->has('visitors.data', 1)
        ->missing('visitors.data.0.identification_number'));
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
            'identification_number' => 'ID-'.uniqid(),
        ]);

        $response->assertSessionHasErrors('identification_type');
    }
});
