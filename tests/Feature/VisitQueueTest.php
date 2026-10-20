<?php

use App\Models\Appointment;
use App\Models\Visit;
use App\Services\ServiceAvailabilityService;
use App\Services\VisitQueueService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

function queueVisitAttributes(): array
{
    $visit = Visit::factory()->make();

    return $visit->only(['visitor_id', 'service_id', 'visit_source', 'visit_status']);
}

test('registration creation never allocates a queue number', function (): void {
    $queue = app(VisitQueueService::class);
    foreach (['2026-09-05 08:00', '2026-09-05 09:00', '2026-09-06 08:00'] as $time) {
        $visit = $queue->create(queueVisitAttributes(), CarbonImmutable::parse($time, 'Asia/Jakarta'));
        expect($visit->ticket_number)->toBeNull()->and($visit->queue_number)->toBeNull()
            ->and($visit->team_id)->toBeNull()->and($visit->staff_id)->toBeNull()
            ->and($visit->queueLabel())->toStartWith('Registrasi ');
    }
    $this->assertDatabaseCount('service_ticket_issuances', 0);
});

test('registration operational date preserves Jakarta midnight without issuing a ticket', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-05 17:30:00', 'UTC'));
    $visit = app(VisitQueueService::class)->create(queueVisitAttributes(), CarbonImmutable::parse('2026-09-05 17:30:00', 'UTC'));
    expect(app(ServiceAvailabilityService::class)->visitOperationalDate($visit))->toBe('2026-09-06');
});

test('historical visit without queue remains valid', function (): void {
    $visit = Visit::factory()->create(['queue_date' => null, 'queue_number' => null]);
    expect($visit->fresh()->queue_date)->toBeNull()->and($visit->fresh()->queue_number)->toBeNull();
});

test('database prevents duplicate official visit ticket on the same date', function (): void {
    Visit::factory()->create(['queue_date' => '2026-09-05', 'ticket_number' => 'WT-01']);
    expect(fn () => Visit::factory()->create(['queue_date' => '2026-09-05', 'ticket_number' => 'WT-01']))->toThrow(QueryException::class);
});

test('legacy appointment child creation does not issue retroactive numbers and is idempotent', function (): void {
    $appointment = Appointment::factory()->create(['ticket_number' => null]);
    $queue = app(VisitQueueService::class);
    $child = $queue->createForAppointment($appointment);
    expect($child->ticket_number)->toBeNull()->and($queue->createForAppointment($appointment)->id)->toBe($child->id);
    $this->assertDatabaseCount('service_ticket_issuances', 0);
});

test('failed registration never consumes an issuance counter', function (): void {
    expect(fn () => app(VisitQueueService::class)->create([]))->toThrow(QueryException::class);
    $this->assertDatabaseCount('service_queue_counters', 0);
    $this->assertDatabaseCount('service_ticket_issuances', 0);
});
