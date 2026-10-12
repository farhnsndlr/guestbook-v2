<?php

use App\Enums\ServiceWorkflowType;
use App\Models\Service;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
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
        } else {
            Service::create([
                'code' => 'KORESPONDENSI-PIMPINAN',
                'name' => 'Korespondensi Pimpinan',
                'description' => 'Korespondensi dan permohonan layanan pimpinan',
                'is_active' => true,
                'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            ]);
        }
    }

    public function down(): void
    {
        // Keep service to avoid foreign key cascading
    }
};
