<?php

use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\GoogleCalendarOutboxItem;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\RbacService;
use App\Services\StaffAssignmentService;
use App\Services\StaffService;
use App\Services\TeamManagementService;
use Database\Seeders\AppointmentSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Mail::fake();
    Http::preventStrayRequests();
    $this->mapping = app(StaffAssignmentService::class);
    $this->service = Service::factory()->create(['is_active' => true]);
    $this->team = Team::factory()->create(['is_active' => true]);
    $this->team->services()->attach($this->service, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $this->staff = Staff::factory()->create(['is_active' => true, 'email' => 'pic@example.test']);
    app(TeamManagementService::class)->addMember($this->team, $this->staff);
});

test('mapping without user is idempotent and supports multiple services without changing membership', function (): void {
    $second = Service::factory()->create(['is_active' => true]);
    $this->team->services()->attach($second, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $membership = $this->staff->teamMemberships()->get()->toArray();
    $this->mapping->assign($this->staff, $this->service->id);
    $this->mapping->assign($this->staff, $this->service->id);
    $this->mapping->assign($this->staff, $second->id);

    expect($this->staff->services()->count())->toBe(2)
        ->and($this->staff->user_id)->toBeNull()
        ->and($this->staff->teamMemberships()->get()->toArray())->toBe($membership);
});

test('mapping uses linked user email instead of invalid staff email', function (): void {
    $user = User::factory()->create(['email' => 'effective@example.test']);
    $this->staff->update(['email' => 'invalid', 'user_id' => $user->id]);
    $this->mapping->assign($this->staff, $this->service->id);
    expect($this->staff->resolveEmail())->toBe($user->email)
        ->and($this->staff->services()->count())->toBe(1)
        ->and($this->staff->fresh()->email)->toBe('invalid');
});

test('empty or invalid effective user email never falls back to valid staff email', function (string $email): void {
    $user = User::factory()->create(['email' => $email]);
    $this->staff->update(['user_id' => $user->id]);
    expect(fn () => $this->mapping->assign($this->staff, $this->service->id))->toThrow(ValidationException::class);
    expect($this->staff->services()->count())->toBe(0);
})->with(['', 'invalid']);

test('invalid staff email is rejected through direct mapping and staff sync', function (string $email): void {
    $this->staff->update(['email' => $email]);
    expect(fn () => $this->mapping->assign($this->staff, $this->service->id))->toThrow(ValidationException::class);
    expect(fn () => app(StaffService::class)->update($this->staff, ['services' => [$this->service->id]]))->toThrow(ValidationException::class);
    expect($this->staff->services()->count())->toBe(0);
})->with(['', 'invalid']);

test('bulk staff mapping is atomic and keeps previous mappings on invalid input', function (): void {
    $this->mapping->assign($this->staff, $this->service->id);
    $valid = Staff::factory()->create(['is_active' => true]);
    $invalid = Staff::factory()->create(['is_active' => true, 'email' => 'invalid']);
    foreach ([$valid, $invalid] as $staff) {
        app(TeamManagementService::class)->addMember($this->team, $staff);
    }
    expect(fn () => $this->mapping->syncStaffForService($this->service, [$valid->id, $invalid->id]))->toThrow(ValidationException::class);
    expect($this->service->staff()->pluck('staff.id')->all())->toBe([$this->staff->id]);
});

test('bulk service sync validates all services before removing existing pivots', function (): void {
    $this->mapping->assign($this->staff, $this->service->id);
    $other = Service::factory()->create(['is_active' => true]);
    expect(fn () => $this->mapping->sync($this->staff, [$other->id]))->toThrow(ValidationException::class);
    expect($this->staff->services()->pluck('services.id')->all())->toBe([$this->service->id]);
});

test('service may map staff from multiple authorized teams', function (): void {
    $otherTeam = Team::factory()->create(['is_active' => true]);
    $otherTeam->services()->attach($this->service, ['id' => (string) Str::uuid(), 'is_active' => true]);
    $otherStaff = Staff::factory()->create(['is_active' => true]);
    app(TeamManagementService::class)->addMember($otherTeam, $otherStaff);
    $this->mapping->syncStaffForService($this->service, [$this->staff->id, $otherStaff->id]);
    expect($this->service->staff()->count())->toBe(2)
        ->and($otherStaff->activeTeams()->sole()->id)->toBe($otherTeam->id);
});

test('staff create mapping failure rolls back staff and membership', function (): void {
    expect(fn () => app(StaffService::class)->create([
        'position_id' => $this->staff->position_id,
        'name' => 'Invalid mapping',
        'email' => 'invalid',
        'is_active' => true,
        'team_ids' => [$this->team->id],
        'services' => [$this->service->id],
    ]))->toThrow(ValidationException::class);
    expect(Staff::where('name', 'Invalid mapping')->exists())->toBeFalse()
        ->and($this->team->memberships()->count())->toBe(1);
});

test('controller mapping cannot bypass effective email validation', function (): void {
    app(RbacService::class)->syncRolesAndPermissions();
    $admin = User::factory()->create();
    $admin->assignRole(RoleName::ADMINISTRATOR->value);
    $this->staff->update(['email' => 'invalid']);
    $this->actingAs($admin)->post(route('staff.services.assign', $this->staff), ['service_id' => $this->service->id])
        ->assertSessionHasErrors('services');
    expect($this->staff->services()->count())->toBe(0);
});

test('mapping changes do not mutate tickets histories or calendar outbox', function (): void {
    $actor = User::factory()->create();
    $records = [
        Visit::factory()->create(['service_id' => $this->service->id, 'staff_id' => $this->staff->id, 'team_id' => $this->team->id]),
        Appointment::factory()->create(['service_id' => $this->service->id, 'staff_id' => $this->staff->id, 'team_id' => $this->team->id]),
    ];
    foreach ($records as $record) {
        $record->assignmentHistories()->create(['new_team_id' => $this->team->id, 'new_staff_id' => $this->staff->id, 'action' => 'assigned', 'assigned_by' => $actor->id]);
    }
    $before = array_map(fn ($record) => [$record->fresh()->getAttributes(), $record->assignmentHistories()->get()->toArray()], $records);
    $this->mapping->assign($this->staff, $this->service->id);
    $this->mapping->remove($this->staff, $this->service->id);
    $after = array_map(fn ($record) => [$record->fresh()->getAttributes(), $record->assignmentHistories()->get()->toArray()], $records);
    expect($after)->toBe($before)
        ->and(GoogleCalendarOutboxItem::count())->toBe(0);
    Mail::assertNothingSent();
});

test('appointment seeder validates mapping and is idempotent', function (): void {
    $this->travelTo(now()->startOfMinute());
    Visitor::factory()->create(['email' => 'pengunjung@ditdaya.kemdiktisaintek.go.id']);
    $this->seed(AppointmentSeeder::class);
    expect(DB::table('staff_service')->count())->toBe(1);
    $this->seed(AppointmentSeeder::class);
    expect(DB::table('staff_service')->count())->toBe(1)
        ->and(Appointment::count())->toBe(1)
        ->and($this->staff->activeTeams()->sole()->id)->toBe($this->team->id);
});

test('appointment seeder cannot bypass invalid email', function (): void {
    Visitor::factory()->create(['email' => 'pengunjung@ditdaya.kemdiktisaintek.go.id']);
    $this->staff->update(['email' => 'invalid']);
    expect(fn () => $this->seed(AppointmentSeeder::class))->toThrow(ValidationException::class);
    expect($this->staff->services()->count())->toBe(0)
        ->and(Appointment::count())->toBe(0);
});
