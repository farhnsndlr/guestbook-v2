<?php

use App\Enums\LeadershipCorrespondenceStatus;
use App\Models\Appointment;
use App\Models\LeadershipCorrespondence;
use App\Models\Visit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

test('leadership correspondence model allows exactly one visit parent', function () {
    $visit = Visit::factory()->create();
    $correspondence = LeadershipCorrespondence::create([
        'visit_id' => $visit->id,
        'appointment_id' => null,
        'status' => LeadershipCorrespondenceStatus::Submitted,
        'submitted_at' => now(),
    ]);

    expect($correspondence->exists)->toBeTrue()
        ->and($correspondence->visit_id)->toBe($visit->id)
        ->and($correspondence->appointment_id)->toBeNull()
        ->and($correspondence->status)->toBe(LeadershipCorrespondenceStatus::Submitted);
});

test('leadership correspondence model allows exactly one appointment parent', function () {
    $appointment = Appointment::factory()->create();
    $correspondence = LeadershipCorrespondence::create([
        'visit_id' => null,
        'appointment_id' => $appointment->id,
        'status' => LeadershipCorrespondenceStatus::Submitted,
        'submitted_at' => now(),
    ]);

    expect($correspondence->exists)->toBeTrue()
        ->and($correspondence->visit_id)->toBeNull()
        ->and($correspondence->appointment_id)->toBe($appointment->id)
        ->and($correspondence->status)->toBe(LeadershipCorrespondenceStatus::Submitted);
});

test('leadership correspondence model rejects both parents null', function () {
    expect(fn () => LeadershipCorrespondence::create([
        'visit_id' => null,
        'appointment_id' => null,
        'status' => LeadershipCorrespondenceStatus::Submitted,
        'submitted_at' => now(),
    ]))->toThrow(ValidationException::class);
});

test('leadership correspondence model rejects both parents present', function () {
    $visit = Visit::factory()->create();
    $appointment = Appointment::factory()->create();

    expect(fn () => LeadershipCorrespondence::create([
        'visit_id' => $visit->id,
        'appointment_id' => $appointment->id,
        'status' => LeadershipCorrespondenceStatus::Submitted,
        'submitted_at' => now(),
    ]))->toThrow(ValidationException::class);
});

test('leadership correspondence database constraint rejects raw insert with both parents null', function () {
    expect(function () {
        DB::table('leadership_correspondences')->insert([
            'id' => (string) Str::uuid(),
            'visit_id' => null,
            'appointment_id' => null,
            'status' => 'Submitted',
            'submitted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    })->toThrow(QueryException::class);
});

test('leadership correspondence database constraint rejects raw insert with both parents filled', function () {
    $visit = Visit::factory()->create();
    $appointment = Appointment::factory()->create();

    expect(function () use ($visit, $appointment) {
        DB::table('leadership_correspondences')->insert([
            'id' => (string) Str::uuid(),
            'visit_id' => $visit->id,
            'appointment_id' => $appointment->id,
            'status' => 'Submitted',
            'submitted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    })->toThrow(QueryException::class);
});

test('leadership correspondence database constraint rejects raw update violating XOR', function () {
    $visit = Visit::factory()->create();
    $id = (string) Str::uuid();

    DB::table('leadership_correspondences')->insert([
        'id' => $id,
        'visit_id' => $visit->id,
        'appointment_id' => null,
        'status' => 'Submitted',
        'submitted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(function () use ($id) {
        DB::table('leadership_correspondences')
            ->where('id', $id)
            ->update(['visit_id' => null]);
    })->toThrow(QueryException::class);
});

test('leadership correspondence default status is Submitted matching enum', function () {
    $visit = Visit::factory()->create();
    $id = (string) Str::uuid();

    DB::table('leadership_correspondences')->insert([
        'id' => $id,
        'visit_id' => $visit->id,
        'appointment_id' => null,
        'submitted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $rawStatus = DB::table('leadership_correspondences')->where('id', $id)->value('status');
    expect($rawStatus)->toBe(LeadershipCorrespondenceStatus::Submitted->value);

    $model = LeadershipCorrespondence::find($id);
    expect($model->status)->toBe(LeadershipCorrespondenceStatus::Submitted);
});
