<?php

namespace App\Services;

use App\Enums\VisitSource;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Team;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

class VisitQueueService
{
    /** @param array<string, mixed> $attributes */
    public function create(array $attributes, ?DateTimeInterface $arrivalTime = null): Visit
    {
        return DB::transaction(function () use ($attributes, $arrivalTime): Visit {
            $arrivedAt = CarbonImmutable::instance($arrivalTime ?? now())->setTimezone('Asia/Jakarta');
            $team = $this->resolveTeam($attributes['team_id'] ?? null, $attributes['service_id'] ?? null);
            $queue = $this->next($arrivedAt, 'walk_in', $team);

            return Visit::create([
                ...$attributes,
                'team_id' => $attributes['team_id'] ?? $team->id,
                'arrived_at' => $arrivedAt->utc(),
                ...$queue,
            ]);
        }, 3);
    }

    public function enqueueWalkIn(Visit $visit, ?DateTimeInterface $arrivalTime = null): Visit
    {
        return DB::transaction(function () use ($visit, $arrivalTime): Visit {
            $lockedVisit = Visit::query()->lockForUpdate()->findOrFail($visit->id);

            if ($lockedVisit->ticket_number !== null && $lockedVisit->queue_number !== null && $lockedVisit->queue_date !== null) {
                return $lockedVisit;
            }

            if ($lockedVisit->visit_source !== VisitSource::WALK_IN->value) {
                throw new \InvalidArgumentException('Hanya kunjungan langsung yang dapat dimasukkan ke antrean ini.');
            }

            $arrivedAt = CarbonImmutable::instance($arrivalTime ?? now())->setTimezone('Asia/Jakarta');
            $team = $this->resolveTeam($lockedVisit->team_id, $lockedVisit->service_id);
            $queue = $this->next($arrivedAt, 'walk_in', $team);

            $lockedVisit->update([
                'arrived_at' => $arrivedAt->utc(),
                'team_id' => $lockedVisit->team_id ?? $team->id,
                ...$queue,
            ]);

            return $lockedVisit;
        }, 3);
    }

    public function createForAppointment(Appointment $appointment, ?DateTimeInterface $arrivalTime = null): Visit
    {
        return DB::transaction(function () use ($appointment, $arrivalTime): Visit {
            $existing = Visit::where('appointment_id', $appointment->id)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            $arrivedAt = CarbonImmutable::instance($arrivalTime ?? now())->setTimezone('Asia/Jakarta');
            $team = $this->resolveTeam($appointment->team_id, $appointment->service_id);

            if (! empty($appointment->ticket_number)) {
                $ticketNumber = $appointment->ticket_number;
                $parts = explode('-', $ticketNumber);
                $queueNumber = (int) end($parts);
                $queue = [
                    'queue_date' => $arrivedAt->toDateString(),
                    'queue_type' => 'appointment',
                    'queue_number' => $queueNumber,
                    'ticket_number' => $ticketNumber,
                ];
            } else {
                $queue = $this->next($arrivedAt, 'appointment', $team);
                $appointment->update([
                    'ticket_number' => $queue['ticket_number'],
                    'team_id' => $appointment->team_id ?? $team->id,
                ]);
            }

            return Visit::create([
                'visitor_id' => $appointment->visitor_id,
                'appointment_id' => $appointment->id,
                'staff_id' => $appointment->staff_id,
                'team_id' => $appointment->team_id ?? $team->id,
                'service_id' => $appointment->service_id,
                'visit_source' => VisitSource::APPOINTMENT->value,
                'visit_status' => 'In Service',
                'arrived_at' => $arrivedAt->utc(),
                ...$queue,
            ]);
        }, 3);
    }

    public function issueTicketForAppointment(Appointment $appointment): string
    {
        if (! empty($appointment->ticket_number)) {
            return $appointment->ticket_number;
        }

        return DB::transaction(function () use ($appointment): string {
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            if (! empty($locked->ticket_number)) {
                return $locked->ticket_number;
            }

            $team = $this->resolveTeam($locked->team_id, $locked->service_id);
            $date = CarbonImmutable::instance($locked->scheduled_at ?? now())->setTimezone('Asia/Jakarta');
            $queue = $this->next($date, 'appointment', $team);

            $locked->update([
                'ticket_number' => $queue['ticket_number'],
                'team_id' => $locked->team_id ?? $team->id,
            ]);

            return $queue['ticket_number'];
        }, 3);
    }

    /**
     * @return array{queue_date: string, queue_type: string, queue_number: int, ticket_number: string}
     */
    public function next(CarbonImmutable $time, string $type, Team $team): array
    {
        $teamCode = strtoupper(trim((string) $team->code));
        if ($teamCode === '') {
            throw new \InvalidArgumentException('Kode Tim Kerja tidak boleh kosong.');
        }

        $date = $time->toDateString();

        DB::table('visit_queue_counters')->insertOrIgnore([
            'queue_date' => $date,
            'queue_type' => $type,
            'team_code' => $teamCode,
            'last_number' => 0,
        ]);

        $counter = DB::table('visit_queue_counters')
            ->where('queue_date', $date)
            ->where('queue_type', $type)
            ->where('team_code', $teamCode)
            ->lockForUpdate()
            ->first();

        $number = ((int) $counter->last_number) + 1;

        if ($number > 99) {
            throw new \OverflowException("Kapasitas nomor tiket untuk tim {$teamCode} pada tanggal {$date} telah mencapai batas maksimum (99).");
        }

        DB::table('visit_queue_counters')
            ->where('queue_date', $date)
            ->where('queue_type', $type)
            ->where('team_code', $teamCode)
            ->update(['last_number' => $number]);

        $prefix = $type === 'appointment' ? 'B' : 'A';
        $padded = str_pad((string) $number, 2, '0', STR_PAD_LEFT);
        $ticketNumber = "{$prefix}-{$teamCode}-{$padded}";

        return [
            'queue_date' => $date,
            'queue_type' => $type,
            'queue_number' => $number,
            'ticket_number' => $ticketNumber,
        ];
    }

    private function resolveTeam(?string $teamId, ?string $serviceId): Team
    {
        if ($teamId) {
            $team = Team::find($teamId);
            if ($team) {
                return $team;
            }
        }

        if ($serviceId) {
            $service = Service::with('activeTeams')->find($serviceId);
            $team = $service?->activeTeams()->orderBy('name')->first();
            if ($team) {
                return $team;
            }
        }

        return Team::query()->active()->orderBy('name')->first()
            ?? Team::firstOrCreate(
                ['code' => 'UMUM'],
                ['name' => 'Tim Layanan Umum', 'is_active' => true]
            );
    }
}
