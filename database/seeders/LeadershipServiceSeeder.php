<?php

namespace Database\Seeders;

use App\Enums\ServiceWorkflowType;
use App\Models\Service;
use Illuminate\Database\Seeder;

class LeadershipServiceSeeder extends Seeder
{
    public function run(): void
    {
        Service::updateOrCreate(
            ['name' => 'Korespondensi Pimpinan'],
            [
                'code' => 'KORESPONDENSI-PIMPINAN',
                'description' => 'Korespondensi dan permohonan layanan pimpinan',
                'is_active' => true,
                'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            ],
        );
    }
}
