<?php

namespace Database\Seeders;

use App\Enums\ServiceWorkflowType;
use App\Models\Service;
use Illuminate\Database\Seeder;

class LeadershipServiceSeeder extends Seeder
{
    public function run(): void
    {
        $existing = Service::query()
            ->where('code', 'KORESPONDENSI-PIMPINAN')
            ->orWhere('workflow_type', ServiceWorkflowType::LeadershipCorrespondence)
            ->orWhere('name', 'Korespondensi Pimpinan')
            ->first();

        if ($existing) {
            $existing->update([
                'code' => 'KORESPONDENSI-PIMPINAN',
                'name' => 'Korespondensi Pimpinan',
                'description' => 'Korespondensi dan permohonan layanan pimpinan',
                'is_active' => true,
                'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            ]);

            return;
        }

        Service::create([
            'code' => 'KORESPONDENSI-PIMPINAN',
            'name' => 'Korespondensi Pimpinan',
            'description' => 'Korespondensi dan permohonan layanan pimpinan',
            'is_active' => true,
            'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
        ]);
    }
}
