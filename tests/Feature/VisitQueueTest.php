<?php

use App\Models\Appointment;
use App\Models\Visit;
use App\Services\VisitQueueService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

function queueVisitAttributes(): array
{
    $visit = Visit::factory()->make();

    return $visit->only([
        'visitor_id', 'appointment_id', 'staff_id', 'service_id', 'visit_source',
        'visit_status', 'institution_name', 'visitor_position', 'notes',
    ]);
}

test('queue numbers increment daily and restart on another date', function () {
    $queue = app(VisitQueueService::class);

    $first = $queue->create(queueVisitAttributes(), CarbonImmutable::parse('2026-09-05 08:00', 'Asia/Jakarta'));
    $second = $queue->create(queueVisitAttributes(), CarbonImmutable::parse('2026-09-05 09:00', 'Asia/Jakarta'));
    $nextDay = $queue->create(queueVisitAttributes(), CarbonImmutable::parse('2026-09-06 08:00', 'Asia/Jakarta'));

    expect($first->queue_date->toDateString())->toBe('2026-09-05')
        ->and($first->queue_type)->toBe('walk_in')
        ->and($first->queue_number)->toBe(1)
        ->and($second->queue_number)->toBe(2)
        ->and($nextDay->queue_date->toDateString())->toBe('2026-09-06')
        ->and($nextDay->queue_number)->toBe(1);
});

test('queue date follows Asia Jakarta at UTC date boundary', function () {
    $visit = app(VisitQueueService::class)->create(
        queueVisitAttributes(),
        CarbonImmutable::parse('2026-09-05 17:30:00', 'UTC'),
    );

    expect($visit->queue_date->toDateString())->toBe('2026-09-06')
        ->and($visit->queue_number)->toBe(1);
});

test('historical visit without queue remains valid', function () {
    $visit = Visit::factory()->create(['queue_date' => null, 'queue_number' => null]);

    expect($visit->fresh()->queue_date)->toBeNull()
        ->and($visit->fresh()->queue_number)->toBeNull();
});

test('database prevents duplicate queue number for same date and type', function () {
    Visit::factory()->create(['queue_date' => '2026-09-05', 'queue_type' => 'walk_in', 'queue_number' => 1]);
    Visit::factory()->create(['queue_date' => '2026-09-05', 'queue_type' => 'appointment', 'queue_number' => 1]);

    expect(fn () => Visit::factory()->create(['queue_date' => '2026-09-05', 'queue_type' => 'walk_in', 'queue_number' => 1]))
        ->toThrow(QueryException::class);
});

test('appointment queue allocates independently and only once when service starts', function () {
    $queue = app(VisitQueueService::class);
    $firstAppointment = Appointment::factory()->create();
    $secondAppointment = Appointment::factory()->create();
    $time = CarbonImmutable::parse('2026-09-05 09:00', 'Asia/Jakarta');

    $first = $queue->createForAppointment($firstAppointment, $time);
    $duplicate = $queue->createForAppointment($firstAppointment, $time);
    $second = $queue->createForAppointment($secondAppointment, $time);
    $nextDay = $queue->createForAppointment(Appointment::factory()->create(), $time->addDay());

    expect($first->queue_type)->toBe('appointment')
        ->and($first->queue_number)->toBe(1)
        ->and($duplicate->id)->toBe($first->id)
        ->and($second->queue_number)->toBe(2)
        ->and($nextDay->queue_number)->toBe(1);
});

test('queue assignment rolls back counter when visit creation fails', function () {
    $queue = app(VisitQueueService::class);

    expect(fn () => $queue->create([], CarbonImmutable::parse('2026-09-05', 'Asia/Jakarta')))
        ->toThrow(QueryException::class);

    $visit = $queue->create(queueVisitAttributes(), CarbonImmutable::parse('2026-09-05', 'Asia/Jakarta'));

    expect($visit->queue_number)->toBe(1);
});
