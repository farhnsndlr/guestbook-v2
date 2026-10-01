<?php

use App\Enums\RoleName;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Services\RbacService;
use App\Services\ServiceAvailabilityService;
use App\Services\TeamAttendanceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    app(RbacService::class)->syncRolesAndPermissions();
    $this->travelTo(now()->parse('2026-10-01 18:00:00 UTC'));
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleName::ADMINISTRATOR->value);
});

test('all legacy attendance route names and URLs are removed', function () {
    $this->actingAs($this->admin);
    foreach ([
        ['GET', '/pegawai/absen', 'staff.attendance.index'],
        ['POST', '/pegawai/absen', 'staff.attendance.store'],
        ['GET', '/staff-attendances', 'staff-attendances.index'],
        ['POST', '/staff-attendances', 'staff-attendances.store'],
        ['GET', '/staff-attendances/export', 'staff-attendances.export'],
        ['POST', '/staff-attendances/self-check-in', 'staff-attendances.self-check-in'],
        ['GET', '/staff-attendances/services/'.Str::uuid(), 'staff-attendances.services.show'],
        ['PATCH', '/staff-attendances/'.Str::uuid(), 'staff-attendances.update'],
    ] as [$method, $uri, $name]) {
        expect(Route::has($name))->toBeFalse();
        $this->call($method, $uri)->assertNotFound();
    }
});

test('attendance index and workbook exclude unique personal fixture values', function () {
    $staff = Staff::factory()->create([
        'name' => 'PRIVATE_STAFF_'.Str::uuid(),
        'email' => 'private-'.Str::uuid().'@example.test',
    ]);
    $legacy = StaffAttendance::factory()->create(['staff_id' => $staff]);
    $team = Team::factory()->create(['name' => 'VISIBLE_TEAM_'.Str::uuid(), 'is_active' => true]);
    TeamAttendance::factory()->create(['team_id' => $team, 'attendance_date' => '2026-10-02', 'recorded_by' => $this->admin]);
    $response = $this->actingAs($this->admin)->get(route('team-attendances.index'))->assertOk();
    $json = json_encode($response->viewData('page')['props'], JSON_THROW_ON_ERROR);
    foreach ([$staff->id, $staff->name, $staff->email, $legacy->id] as $secret) {
        expect($json)->not->toContain($secret);
    }
    expect($json)->toContain($team->name);
    $download = $this->get(route('team-attendances.export'))->assertDownload();
    $book = IOFactory::load($download->baseResponse->getFile()->getPathname());
    try {
        $cells = json_encode($book->getActiveSheet()->toArray(), JSON_THROW_ON_ERROR);
        foreach ([$staff->id, $staff->name, $staff->email, $legacy->id] as $secret) {
            expect($cells)->not->toContain($secret);
        }
        expect($cells)->toContain($team->name);
    } finally {
        $book->disconnectWorksheets();
    }
});

test('migration up down up preserves legacy rows logs indexes and foreign keys', function () {
    $legacy = StaffAttendance::factory()->create();
    $rows = DB::table('staff_attendances')->get()->toArray();
    $logs = DB::table('staff_attendance_logs')->get()->toArray();
    expect($logs)->not->toBeEmpty();
    $migration = require database_path('migrations/2026_10_01_065701_create_team_attendances_table.php');
    $migration->down();
    expect(Schema::hasTable('team_attendances'))->toBeFalse();
    $migration->up();
    $indexes = collect(Schema::getIndexes('team_attendances'));
    expect($indexes->contains(fn (array $index) => $index['unique'] && $index['columns'] === ['team_id', 'attendance_date']))->toBeTrue()
        ->and($indexes->contains(fn (array $index) => $index['columns'] === ['attendance_date', 'status']))->toBeTrue();
    $keys = collect(Schema::getForeignKeys('team_attendances'));
    foreach (['team_id' => 'teams', 'recorded_by' => 'users', 'updated_by' => 'users'] as $column => $table) {
        $key = $keys->first(fn (array $key) => $key['columns'] === [$column]);
        expect($key)->not->toBeNull()->and($key['foreign_table'])->toBe($table)
            ->and(strtolower($key['on_delete']))->toBe('restrict');
    }
    expect(DB::table('staff_attendances')->get()->toArray())->toEqual($rows)
        ->and(DB::table('staff_attendance_logs')->get()->toArray())->toEqual($logs)
        ->and($legacy->fresh())->not->toBeNull();
    TeamAttendance::factory()->create();
    expect(TeamAttendance::count())->toBe(1);
});

test('workbook exports all filtered rows not current page and binds formulas as text', function () {
    $teams = Team::factory()->count(16)->create(['is_active' => true]);
    $teams->first()->update(['name' => '=HYPERLINK("https://example.test","unsafe")']);
    foreach ($teams as $team) {
        TeamAttendance::factory()->create(['team_id' => $team, 'attendance_date' => '2026-10-02', 'recorded_by' => $this->admin, 'recorded_at' => '2026-10-01 18:00:00']);
    }
    TeamAttendance::factory()->create(['attendance_date' => '2026-10-02', 'status' => 'absent']);
    $download = $this->actingAs($this->admin)->get(route('team-attendances.export', ['date' => '2026-10-02', 'status' => 'present', 'page' => 2]))
        ->assertDownload('Kehadiran_Unit_2026-10-02.xlsx');
    $book = IOFactory::load($download->baseResponse->getFile()->getPathname());
    try {
        $sheet = $book->getActiveSheet();
        $rows = $sheet->toArray();
        expect($rows)->toHaveCount(17)
            ->and($rows[0])->toBe(['Tanggal', 'Kode Unit', 'Unit Kerja', 'Status', 'Dicatat Oleh', 'Waktu Pencatatan (WIB)']);
        foreach (array_slice($rows, 1) as $row) {
            expect($row[0])->toBe('2026-10-02')->and($row[3])->toBe('present')
                ->and($row[4])->toBe($this->admin->name)->and($row[5])->toBe('2026-10-02 01:00:00');
        }
        expect($sheet->getCell('C2')->getValue())->toBe($teams->first()->name)
            ->and($sheet->getCell('C2')->getDataType())->toBe(DataType::TYPE_STRING);
    } finally {
        $book->disconnectWorksheets();
    }
});

test('bulk attendance records each selected team once and replay preserves audit', function () {
    $teams = Team::factory()->count(2)->create(['is_active' => true]);
    $payload = ['team_ids' => $teams->modelKeys(), 'attendance_date' => '2026-10-02', 'status' => 'present'];
    $this->actingAs($this->admin)->post(route('team-attendances.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
    expect(TeamAttendance::count())->toBe(2);
    $original = TeamAttendance::orderBy('team_id')->get()->toArray();
    $this->travel(1)->hours();
    $this->post(route('team-attendances.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
    expect(TeamAttendance::orderBy('team_id')->get()->toArray())->toBe($original);
});

test('bulk invalid member rejects whole batch without changing existing records', function () {
    $existing = TeamAttendance::factory()->create(['attendance_date' => '2026-10-02']);
    $new = Team::factory()->create(['is_active' => true]);
    $inactive = Team::factory()->create(['is_active' => false]);
    $original = $existing->fresh()->getAttributes();
    $this->actingAs($this->admin)->post(route('team-attendances.store'), [
        'team_ids' => [$existing->team_id, $new->id, $inactive->id], 'attendance_date' => '2026-10-02', 'status' => 'absent',
    ])->assertSessionHasErrors('team_ids.2');
    expect(TeamAttendance::count())->toBe(1)->and($existing->fresh()->getAttributes())->toBe($original);
});

test('bulk write failure rolls back earlier writes in same batch', function () {
    $teams = Team::factory()->count(2)->create(['is_active' => true]);
    $writes = 0;
    $event = 'eloquent.creating: '.TeamAttendance::class;
    Event::listen($event, function () use (&$writes): void {
        if (++$writes === 2) {
            throw new RuntimeException('Injected attendance storage failure');
        }
    });
    $this->withoutExceptionHandling();
    try {
        expect(fn () => $this->actingAs($this->admin)->post(route('team-attendances.store'), [
            'team_ids' => $teams->modelKeys(), 'attendance_date' => '2026-10-02', 'status' => 'present',
        ]))->toThrow(RuntimeException::class, 'Injected attendance storage failure');
        expect($writes)->toBe(2)->and(TeamAttendance::count())->toBe(0);
    } finally {
        Event::forget($event);
    }
});

test('notes persist can be corrected and can be explicitly cleared', function () {
    $team = Team::factory()->create(['is_active' => true]);
    $this->actingAs($this->admin)->post(route('team-attendances.store'), [
        'team_id' => $team->id, 'attendance_date' => '2026-10-02', 'status' => 'present', 'notes' => 'Catatan awal',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $attendance = TeamAttendance::sole();
    expect($attendance->getAttribute('notes'))->toBe('Catatan awal');
    $this->patch(route('team-attendances.update', $attendance), ['status' => 'present', 'notes' => 'Koreksi'])->assertSessionHasNoErrors();
    expect($attendance->fresh()->getAttribute('notes'))->toBe('Koreksi');
    $this->patch(route('team-attendances.update', $attendance), ['status' => 'present', 'notes' => null])->assertSessionHasNoErrors();
    expect($attendance->fresh()->getAttribute('notes'))->toBeNull();
});

test('notes reject non strings and values beyond 2000 characters', function (mixed $notes) {
    $this->actingAs($this->admin)->post(route('team-attendances.store'), [
        'team_id' => Team::factory()->create()->id, 'attendance_date' => '2026-10-02', 'status' => 'present', 'notes' => $notes,
    ])->assertSessionHasErrors('notes');
    expect(TeamAttendance::count())->toBe(0);
})->with([[['invalid']], [str_repeat('x', 2001)]]);

test('stale team instance cannot bypass locked active state recheck', function () {
    $stale = Team::factory()->create(['is_active' => true]);
    Team::whereKey($stale->id)->update(['is_active' => false]);
    expect(fn () => app(TeamAttendanceService::class)->recordAttendance($stale, '2026-10-02', 'present', $this->admin))
        ->toThrow(ValidationException::class);
    expect(TeamAttendance::count())->toBe(0);
});

test('team locks use deterministic order and duplicate collapse inside transaction', function () {
    $ids = Team::factory()->count(3)->create()->modelKeys();
    sort($ids);
    DB::transaction(function () use ($ids) {
        expect(app(ServiceAvailabilityService::class)->lockTeams([$ids[2], $ids[0], $ids[1], $ids[0]])->modelKeys())->toBe($ids);
    });
});
