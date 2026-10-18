<?php

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Services\RbacService;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    app(RbacService::class)->syncRolesAndPermissions();
    Mail::fake();
    Http::preventStrayRequests();
    config(['inertia.ssr.enabled' => false]);
    $this->service = Service::factory()->create(['is_active' => true]);
    $this->team = Team::factory()->create(['is_active' => true]);
    $this->team->services()->attach($this->service, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $this->staff = Staff::factory()->create(['name' => 'Pegawai Mapping UI', 'is_active' => true]);
    app(TeamManagementService::class)->addMember($this->team, $this->staff);
});

test('authorized users can see filtered mapping and mutate through existing endpoints', function (string $role): void {
    $user = User::factory()->create()->assignRole($role);
    $this->actingAs($user)->get(route('service-staff-mapping.index', ['service_id' => $this->service->id, 'search' => 'Mapping UI', 'team_id' => $this->team->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->component('service-staff-mapping/index')
        ->where('auth.can.manageServiceStaffMapping', true)
        ->where('auth.can.manageServiceOwnership', $role === RoleName::ADMINISTRATOR->value)
        ->has('staff.data', 1)->where('staff.data.0.id', $this->staff->id)
        ->where('staff.data.0.mapped', false)->where('staff.data.0.unavailable_reason', null)
        ->where('staff.data.0.teams.0.id', $this->team->id));
    $this->post(route('staff.services.assign', $this->staff), ['service_id' => $this->service->id])->assertSessionHas('success');
    $this->get(route('service-staff-mapping.index', ['service_id' => $this->service->id, 'search' => 'Mapping UI']))->assertInertia(fn (Assert $page) => $page->where('staff.data.0.mapped', true));
    $this->delete(route('staff.services.remove', [$this->staff, $this->service]))->assertSessionHas('success');
    expect($this->staff->services()->count())->toBe(0);
})->with([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);

test('unprivileged roles and guests cannot access mapping page', function (string $role): void {
    $user = User::factory()->create()->assignRole($role);
    $this->actingAs($user)->get(route('service-staff-mapping.index'))->assertForbidden();
})->with([RoleName::STAFF->value, RoleName::REGISTERED_VISITOR->value, RoleName::LEADERSHIP_SECRETARY->value]);

test('mapping navigation uses petugas per layanan without exposing ownership menu', function (): void {
    $layout = file_get_contents(resource_path('js/layouts/admin/admin-dashboard-layout.tsx'));
    $page = file_get_contents(resource_path('js/pages/service-staff-mapping/index.tsx'));

    expect($layout)
        ->toContain("label: 'Petugas per Layanan'", 'auth.can?.manageServiceStaffMapping', "label: 'Tim Kerja'", "label: 'Layanan'")
        ->not->toContain('Penanggung Jawab Layanan', "'/service-ownership'", 'auth.can?.manageServiceOwnership', 'Mapping Pegawai–Layanan');
    expect($page)
        ->toContain('<Head title="Petugas per Layanan" />', '>Petugas per Layanan</h1>')
        ->not->toContain('Mapping Pegawai–Layanan');
});

test('guest mapping page redirects to login', function (): void {
    $this->get(route('service-staff-mapping.index'))->assertRedirect(route('login'));
});

test('search includes effective linked email and team filter excludes other teams', function (): void {
    $user = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    $linked = User::factory()->create(['email' => 'effective-ui@example.test']);
    $this->staff->update(['user_id' => $linked->id]);
    $this->actingAs($user)->get(route('service-staff-mapping.index', ['search' => $linked->email]))
        ->assertInertia(fn (Assert $page) => $page->has('staff.data', 1)->where('staff.data.0.email', $linked->email));
    $other = Team::factory()->create();
    $this->get(route('service-staff-mapping.index', ['team_id' => $other->id]))
        ->assertInertia(fn (Assert $page) => $page->has('staff.data', 0));
});

test('invalid email reason is displayed and backend rejects tampered mapping', function (): void {
    $user = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    $this->staff->update(['email' => 'invalid']);
    $this->actingAs($user)->get(route('service-staff-mapping.index', ['search' => 'Mapping UI']))
        ->assertInertia(fn (Assert $page) => $page->where('staff.data.0.email', null)
            ->where('staff.data.0.unavailable_reason', 'Email efektif kosong atau tidak valid.'));
    $this->post(route('staff.services.assign', $this->staff), ['service_id' => $this->service->id])->assertSessionHasErrors('services');
    expect($this->staff->services()->count())->toBe(0);
});

test('inactive services are excluded and multiple service mappings remain supported', function (): void {
    $user = User::factory()->create()->assignRole(RoleName::FRONT_OFFICE->value);
    Service::factory()->create(['is_active' => false]);
    $other = Service::factory()->create(['is_active' => true]);
    $this->team->services()->attach($other, ['id' => (string) Str::uuid(), 'is_active' => true]);
    app(StaffAssignmentService::class)->assign($this->staff, $this->service->id);
    app(StaffAssignmentService::class)->assign($this->staff, $other->id);
    $this->actingAs($user)->get(route('service-staff-mapping.index', ['service_id' => $other->id, 'search' => 'Mapping UI']))
        ->assertInertia(fn (Assert $page) => $page->has('services', 3)->where('selectedServiceId', $other->id)->where('staff.data.0.mapped', true));
    expect($this->staff->services()->count())->toBe(2);
});
