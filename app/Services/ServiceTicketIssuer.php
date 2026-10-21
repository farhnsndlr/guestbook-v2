<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

class ServiceTicketIssuer
{
    public function __construct(private QueueNamespaceApprovalService $queueNamespaces) {}

    /** @return array<string, mixed> */
    public function issue(Visit|Appointment $source): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Ticket issuance requires the assignment transaction.');
        }
        $source = $source::query()->lockForUpdate()->findOrFail($source->id);
        if ($source->ticket_issuance_id !== null) {
            $issuance = DB::table('service_ticket_issuances')->where('id', $source->ticket_issuance_id)->first();
            if ($issuance === null) {
                throw new LogicException('Ticket issuance snapshot is missing.');
            }

            return ['ticket_issuance_id' => $issuance->id, 'issued_team_id' => $issuance->issued_team_id,
                'ticket_issued_at' => $issuance->ticket_issued_at, 'queue_date' => $issuance->queue_date,
                'queue_number' => $issuance->queue_number, 'ticket_number' => $issuance->ticket_number];
        }
        if ($source->ticket_number !== null) {
            throw new LogicException('Existing ticket numbers must not be reissued.');
        }
        if ($source->ticket_lifecycle_version === null) {
            throw new LogicException('Legacy unnumbered records require explicit manual resolution, not automatic issuance.');
        }
        $service = Service::query()->findOrFail($source->service_id);
        $staff = Staff::query()->findOrFail($source->staff_id);
        $team = app(AssignmentValidationService::class)->eligibleTeam($service, $staff);
        if ($source->team_id !== $team->id || $source->assigned_at === null || $source->assigned_by === null) {
            throw new LogicException('Official PIC assignment is required before ticket issuance.');
        }
        $date = $source instanceof Appointment
            ? app(ServiceAvailabilityService::class)->appointmentOperationalDate($source)
            : app(ServiceAvailabilityService::class)->visitOperationalDate($source);
        $type = $source instanceof Appointment ? 'appointment' : 'walk_in';
        $counterKey = ['queue_date' => $date, 'queue_type' => $type, 'service_id' => $service->id];
        $counter = DB::table('service_queue_counters')->where($counterKey)->lockForUpdate()->first();
        if ($counter === null) {
            // New, proven-empty namespaces are provisioned automatically; historical
            // or inconsistent ones still require explicit administrator approval.
            $this->queueNamespaces->provisionIfEmpty($service, $date, $type);
            $counter = DB::table('service_queue_counters')->where($counterKey)->lockForUpdate()->first();
            if ($counter === null) {
                throw new LogicException('Queue namespace provisioning failed.');
            }
        }
        $number = $counter->last_number + 1;
        if ($number > 99) {
            throw ValidationException::withMessages(['staff_id' => 'Kapasitas nomor antrean layanan pada tanggal ini telah mencapai batas maksimum (99).']);
        }
        $prefix = strtoupper(trim((string) $service->queue_prefix));
        if ($prefix === '') {
            throw new LogicException('A service queue prefix is required.');
        }
        $ticket = ($type === 'walk_in' ? 'W' : 'A').$prefix.'-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT);
        $appointmentCollision = Appointment::withTrashed()
            ->where('ticket_number', $ticket)
            ->where(function ($query) use ($date): void {
                $query->whereDate('queue_date', $date)
                    ->orWhere(fn ($query) => $query->whereNull('queue_date')->whereDate('scheduled_at', $date));
            })->exists();
        if (Visit::withTrashed()->whereDate('queue_date', $date)->where('ticket_number', $ticket)->exists()
            || $appointmentCollision) {
            throw ValidationException::withMessages(['staff_id' => 'Nomor berbenturan dengan histori. Rekonsiliasi administrator diperlukan; nomor tidak diterbitkan.']);
        }
        $id = (string) Str::uuid();
        $issuedAt = now();
        DB::table('service_ticket_issuances')->insert([
            'id' => $id, 'source_type' => $source->getMorphClass(), 'source_id' => $source->id,
            'service_id' => $service->id, 'issued_team_id' => $team->id,
            'queue_date' => $date, 'queue_type' => $type, 'queue_number' => $number,
            'ticket_number' => $ticket, 'ticket_issued_at' => $issuedAt,
        ]);
        DB::table('service_queue_counters')->where($counterKey)->update(['last_number' => $number]);

        $snapshot = ['ticket_issuance_id' => $id, 'issued_team_id' => $team->id, 'ticket_issued_at' => $issuedAt,
            'queue_date' => $date, 'queue_number' => $number, 'ticket_number' => $ticket];
        $source->forceFill($snapshot + ($source instanceof Visit ? ['queue_type' => $type] : []))->save();

        return $snapshot;
    }
}
