<?php

use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Models\Position;
use App\Models\Service;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
});

test('visit form filters present staff by selected date and service id using latest staff name', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $service = Service::factory()->create(['name' => 'Layanan Beasiswa', 'is_active' => true]);
    $otherService = Service::factory()->create(['is_active' => true]);
    $position = Position::factory()->create();
    $present = Staff::factory()->create(['position_id' => $position->id, 'name' => 'Nama Lama', 'is_active' => true]);
    $absent = Staff::factory()->create(['position_id' => $position->id, 'is_active' => true]);
    $otherDate = Staff::factory()->create(['position_id' => $position->id, 'is_active' => true]);
    $otherServiceStaff = Staff::factory()->create(['position_id' => $position->id, 'is_active' => true]);
    $present->services()->attach($service);
    $absent->services()->attach($service);
    $otherDate->services()->attach($service);
    $otherServiceStaff->services()->attach($otherService);

    StaffAttendance::factory()->create(['staff_id' => $present->id, 'attendance_date' => '2026-09-09', 'status' => StaffAttendanceStatus::Present]);
    StaffAttendance::factory()->create(['staff_id' => $absent->id, 'attendance_date' => '2026-09-09', 'status' => StaffAttendanceStatus::Absent]);
    StaffAttendance::factory()->create(['staff_id' => $otherDate->id, 'attendance_date' => '2026-09-10', 'status' => StaffAttendanceStatus::Present]);
    StaffAttendance::factory()->create(['staff_id' => $otherServiceStaff->id, 'attendance_date' => '2026-09-09', 'status' => StaffAttendanceStatus::Present]);
    $present->update(['name' => 'Nama Terbaru']);

    $this->actingAs($admin)->get(route('visits.create', ['visit_date' => '2026-09-09', 'service_id' => $service->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('visits/create')
            ->where('visitDate', '2026-09-09')
            ->has('staff', 1)
            ->where('staff.0.id', $present->id)
            ->where('staff.0.name', 'Nama Terbaru'));

    $this->actingAs($admin)->get(route('visits.create', ['visit_date' => '2026-09-10', 'service_id' => $service->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('staff', 1)
            ->where('staff.0.id', $otherDate->id));

    $this->actingAs($admin)->get(route('visits.create', ['visit_date' => '2026-09-09', 'service_id' => $otherService->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('staff', 1)
            ->where('staff.0.id', $otherServiceStaff->id));
});

test('backend accepts available staff and rejects unavailable staff with same availability rule', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $staff = Staff::factory()->create(['is_active' => true]);
    $service = Service::factory()->create(['is_active' => true]);
    $visitor = Visitor::factory()->create();
    $staff->services()->attach($service);
    StaffAttendance::factory()->create([
        'staff_id' => $staff->id,
        'attendance_date' => '2026-09-09',
        'status' => StaffAttendanceStatus::Present,
    ]);
    Storage::fake('assignment-letters');

    $this->actingAs($admin)->post(route('visits.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_date' => '2026-09-09',
        'letter' => UploadedFile::fake()->create('surat.pdf', 10, 'application/pdf'),
    ])->assertRedirect(route('visits.index'));

    expect(Visit::query()->count())->toBe(1);

    $this->actingAs($admin)->post(route('visits.store'), [
        'visitor_id' => $visitor->id,
        'staff_id' => $staff->id,
        'service_id' => $service->id,
        'visit_source' => 'Walk-in',
        'visit_date' => '2026-09-10',
        'letter' => UploadedFile::fake()->create('surat-lain.pdf', 10, 'application/pdf'),
    ])->assertSessionHas('error', 'Pegawai tidak berstatus hadir pada tanggal kunjungan yang dipilih.');

    expect(Visit::query()->count())->toBe(1);
});

test('visit form returns empty staff when service is not selected or empty', function () {
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $service = Service::factory()->create(['is_active' => true]);
    $staff = Staff::factory()->create(['is_active' => true]);
    $staff->services()->attach($service);
    StaffAttendance::factory()->create([
        'staff_id' => $staff->id,
        'attendance_date' => '2026-09-09',
        'status' => StaffAttendanceStatus::Present,
    ]);

    $this->actingAs($admin)->get(route('visits.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('visits/create')
            ->has('staff', 0)
            ->where('serviceId', null));

    $this->actingAs($admin)->get(route('visits.create', ['service_id' => '', 'visit_date' => '2026-09-09']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('visits/create')
            ->has('staff', 0)
            ->where('serviceId', null));
});
