<?php

namespace App\Console\Commands;

use App\Models\Service;
use App\Models\User;
use App\Services\QueueNamespaceApprovalService;
use Illuminate\Console\Command;

class ApproveQueueNamespaceCommand extends Command
{
    protected $signature = 'queue:approve-namespace
        {service : Service id or code}
        {date : Operational date (Y-m-d, Asia/Jakarta)}
        {type : walk_in or appointment}
        {baseline : Approved high-water mark (0-99)}
        {--actor= : User id or email recorded as the approver}';

    protected $description = 'Approve or raise a service queue namespace baseline so the ticket issuer may allocate numbers.';

    public function handle(QueueNamespaceApprovalService $approval): int
    {
        $serviceArg = (string) $this->argument('service');
        $service = Service::withTrashed()
            ->where('id', $serviceArg)
            ->orWhere('code', $serviceArg)
            ->first();

        if ($service === null) {
            $this->error("Layanan [{$serviceArg}] tidak ditemukan.");

            return self::FAILURE;
        }

        $actorArg = (string) $this->option('actor');
        $actor = $actorArg === '' ? null : User::query()
            ->where('id', $actorArg)->orWhere('email', $actorArg)->first();

        if ($actor === null) {
            $this->error('Penyetuju tidak ditemukan. Sertakan --actor dengan id atau email pengguna yang berwenang.');

            return self::FAILURE;
        }

        $type = (string) $this->argument('type');
        if (! in_array($type, QueueNamespaceApprovalService::TYPES, true)) {
            $this->error('Jenis antrean harus salah satu dari: '.implode(', ', QueueNamespaceApprovalService::TYPES).'.');

            return self::FAILURE;
        }

        $date = (string) $this->argument('date');
        $baseline = (int) $this->argument('baseline');

        try {
            $result = $approval->approve($service, $date, $type, $baseline, $actor);
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Namespace %s/%s/%s: %s (baseline %d) disetujui oleh %s.',
            $result['queue_date'],
            $result['queue_type'],
            $service->code,
            $result['status'],
            $result['last_number'],
            $actor->name,
        ));

        return self::SUCCESS;
    }
}
