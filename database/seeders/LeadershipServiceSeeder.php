<?php

namespace Database\Seeders;

use App\Enums\ServiceWorkflowType;
use App\Models\Service;
use App\Models\Team;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LeadershipServiceSeeder extends Seeder
{
    public function run(): void
    {
        $team = Team::firstOrCreate(
            ['code' => 'SEKPRI'],
            [
                'name' => 'Sekretariat Pimpinan',
                'description' => 'Unit kerja sekretariat dan penanganan korespondensi pimpinan',
                'is_active' => true,
            ],
        );

        $service = Service::query()
            ->where('code', 'KORESPONDENSI-PIMPINAN')
            ->orWhere('queue_prefix', 'S')
            ->orWhere('workflow_type', ServiceWorkflowType::LeadershipCorrespondence)
            ->orWhere('name', 'Korespondensi Pimpinan')
            ->first();

        if ($service) {
            $service->update([
                'code' => 'KORESPONDENSI-PIMPINAN',
                'name' => 'Korespondensi Pimpinan',
                'queue_prefix' => 'S',
                'description' => 'Korespondensi dan permohonan layanan pimpinan',
                'default_duration_minutes' => 60,
                'is_active' => true,
                'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            ]);
        } else {
            $service = Service::create([
                'code' => 'KORESPONDENSI-PIMPINAN',
                'name' => 'Korespondensi Pimpinan',
                'queue_prefix' => 'S',
                'description' => 'Korespondensi dan permohonan layanan pimpinan',
                'default_duration_minutes' => 60,
                'is_active' => true,
                'workflow_type' => ServiceWorkflowType::LeadershipCorrespondence,
            ]);
        }

        // Attach Korespondensi Pimpinan to Team SEKPRI
        $exists = DB::table('team_service')
            ->where('team_id', $team->id)
            ->where('service_id', $service->id)
            ->exists();

        if (! $exists) {
            $service->teams()->attach($team->id, [
                'id' => (string) Str::uuid(),
                'is_active' => true,
            ]);
        }
    }
}
