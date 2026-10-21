<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Explicitly approve a service queue namespace baseline.
 *
 * The ticket issuer refuses to allocate numbers for a namespace that has no
 * approved counter row. This service is the controlled operational change that
 * creates or raises such a row. It never infers a baseline: the operator states
 * the approved high-water mark, and the service only guards against values that
 * would collide with already issued numbers or move a counter backwards.
 */
class QueueNamespaceApprovalService
{
    public const TYPES = ['walk_in', 'appointment'];

    /** Max supported ordinal, mirrors ServiceTicketIssuer capacity. */
    public const CAPACITY = 99;

    public const UNAPPROVED_MESSAGE = 'Namespace antrean layanan belum disetujui. Minta administrator memverifikasi baseline sebelum menerbitkan nomor.';

    /**
     * Provision the first counter row for a namespace that is proven empty.
     *
     * This is the automatic path for every genuinely new date/service/type
     * namespace. It never guesses a baseline: a namespace that already carries
     * issuance or legacy ticket evidence is refused and must be reconciled
     * explicitly through approve().
     */
    public function provisionIfEmpty(Service $service, string $date, string $type): void
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Jenis antrean [{$type}] tidak dikenal.");
        }

        $queueDate = CarbonImmutable::parse($date, 'Asia/Jakarta')->toDateString();
        $key = ['queue_date' => $queueDate, 'queue_type' => $type, 'service_id' => $service->id];

        if (DB::table('service_queue_counters')->where($key)->exists()) {
            return;
        }

        if ($this->hasUnreconciledHistory($service->id, $queueDate, $type)) {
            throw ValidationException::withMessages(['staff_id' => self::UNAPPROVED_MESSAGE]);
        }

        DB::table('service_queue_counters')->insertOrIgnore($key + ['last_number' => 0]);

        Log::info('queue_namespace.auto_provisioned', [
            'service_id' => $service->id,
            'service_code' => $service->code,
            'queue_date' => $queueDate,
            'queue_type' => $type,
            'baseline' => 0,
        ]);
    }

    /**
     * @return array{status: string, queue_date: string, queue_type: string, service_id: string, last_number: int}
     */
    public function approve(Service $service, string $date, string $type, int $baseline, User $actor): array
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Jenis antrean [{$type}] tidak dikenal.");
        }
        if ($baseline < 0 || $baseline > self::CAPACITY) {
            throw new InvalidArgumentException('Baseline harus berada di antara 0 dan '.self::CAPACITY.'.');
        }
        if (! $actor->hasRole(RoleName::ADMINISTRATOR->value)) {
            throw new InvalidArgumentException('Hanya administrator yang dapat menyetujui baseline namespace antrean.');
        }

        $queueDate = CarbonImmutable::parse($date, 'Asia/Jakarta')->toDateString();

        return DB::transaction(function () use ($service, $queueDate, $type, $baseline, $actor): array {
            $key = ['queue_date' => $queueDate, 'queue_type' => $type, 'service_id' => $service->id];
            $counter = DB::table('service_queue_counters')->where($key)->lockForUpdate()->first();
            $current = $counter === null ? null : (int) $counter->last_number;

            if ($current !== null && $current > $baseline) {
                throw ValidationException::withMessages([
                    'baseline' => "Baseline {$baseline} lebih rendah dari nomor namespace saat ini ({$current}). Nomor antrean tidak boleh mundur.",
                ]);
            }

            $evidence = $this->minimumBaseline($service->id, $queueDate, $type);
            if ($baseline < $evidence) {
                throw ValidationException::withMessages([
                    'baseline' => "Baseline {$baseline} lebih rendah dari nomor yang sudah terbit pada namespace ini ({$evidence}). Rekonsiliasi riwayat sebelum menyetujui.",
                ]);
            }

            if ($current === $baseline) {
                return $this->result('unchanged', $service->id, $queueDate, $type, $baseline);
            }

            if ($counter === null) {
                DB::table('service_queue_counters')->insert($key + ['last_number' => $baseline]);
                $status = 'created';
            } else {
                DB::table('service_queue_counters')->where($key)->update(['last_number' => $baseline]);
                $status = 'raised';
            }

            Log::info('queue_namespace.approved', [
                'actor_id' => $actor->id,
                'service_id' => $service->id,
                'service_code' => $service->code,
                'queue_date' => $queueDate,
                'queue_type' => $type,
                'previous_last_number' => $current,
                'approved_last_number' => $baseline,
                'status' => $status,
            ]);

            return $this->result($status, $service->id, $queueDate, $type, $baseline);
        });
    }

    /**
     * Any number already issued in this namespace, including legacy tickets that
     * carry no queue ordinal. Those cannot be baseline-zeroed automatically.
     */
    private function hasUnreconciledHistory(string $serviceId, string $queueDate, string $type): bool
    {
        if (DB::table('service_ticket_issuances')
            ->where(['queue_date' => $queueDate, 'queue_type' => $type, 'service_id' => $serviceId])
            ->exists()) {
            return true;
        }

        if ($type === 'walk_in') {
            return DB::table('visits')
                ->whereDate('queue_date', $queueDate)
                ->where('queue_type', 'walk_in')
                ->where('service_id', $serviceId)
                ->whereNotNull('ticket_number')
                ->exists();
        }

        return DB::table('appointments')
            ->where('service_id', $serviceId)
            ->whereNotNull('ticket_number')
            ->where(function ($query) use ($queueDate): void {
                $query->whereDate('queue_date', $queueDate)
                    ->orWhere(fn ($query) => $query->whereNull('queue_date')->whereDate('scheduled_at', $queueDate));
            })->exists();
    }

    /**
     * Highest ordinal already recorded for the namespace. Used only to refuse an
     * approval that would let the issuer hand out an existing number again.
     */
    private function minimumBaseline(string $serviceId, string $queueDate, string $type): int
    {
        $issuance = (int) DB::table('service_ticket_issuances')
            ->where(['queue_date' => $queueDate, 'queue_type' => $type, 'service_id' => $serviceId])
            ->max('queue_number');

        if ($type === 'walk_in') {
            $legacy = (int) DB::table('visits')
                ->whereDate('queue_date', $queueDate)
                ->where('queue_type', 'walk_in')
                ->where('service_id', $serviceId)
                ->whereNotNull('ticket_number')
                ->max('queue_number');
        } else {
            $legacy = (int) DB::table('appointments')
                ->whereDate('scheduled_at', $queueDate)
                ->where('service_id', $serviceId)
                ->whereNotNull('ticket_number')
                ->max('queue_number');
        }

        return max($issuance, $legacy);
    }

    /**
     * @return array{status: string, queue_date: string, queue_type: string, service_id: string, last_number: int}
     */
    private function result(string $status, string $serviceId, string $queueDate, string $type, int $baseline): array
    {
        return [
            'status' => $status,
            'service_id' => $serviceId,
            'queue_date' => $queueDate,
            'queue_type' => $type,
            'last_number' => $baseline,
        ];
    }
}
