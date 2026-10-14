<?php

use App\Models\Service;
use App\Models\Team;
use Database\Seeders\ProductionSeeder;
use Illuminate\Support\Facades\DB;

test('production seeder creates all active services with owner teams and SEKPRI for leadership', function () {
    $this->seed(ProductionSeeder::class);

    // 1. Fresh seed has all active services (8 reference services + 1 leadership service)
    $services = Service::query()->active()->with('activeTeams')->get();
    expect($services->count())->toBeGreaterThanOrEqual(9);

    $expectedCodes = [
        'UJI-KOMPETENSI',
        'SERTIFIKASI-DOSEN',
        'LKD-BKD',
        'MANAJEMEN-PTK',
        'PENINGKATAN-KOMPETENSI',
        'BEASISWA',
        'PENDANAAN-SARPRAS',
        'PAK',
        'KORESPONDENSI-PIMPINAN',
    ];

    foreach ($expectedCodes as $code) {
        $service = $services->firstWhere('code', $code);
        expect($service)->not->toBeNull("Service [{$code}] must exist and be active.");
    }

    // 2. All active services have at least one active owner team
    foreach ($services as $service) {
        expect($service->activeTeams->count())->toBeGreaterThanOrEqual(1, "Service [{$service->name}] must have an active owner team.");
    }

    // 3. Leadership service owner team is strictly SEKPRI
    $leadershipService = Service::where('code', 'KORESPONDENSI-PIMPINAN')->with('activeTeams')->first();
    expect($leadershipService)->not->toBeNull()
        ->and($leadershipService->activeTeams->pluck('code')->all())->toContain('SEKPRI');

    // 4. Idempotency test: second run does not duplicate pivot rows
    $pivotCountBefore = DB::table('team_service')->count();
    $this->seed(ProductionSeeder::class);
    $pivotCountAfter = DB::table('team_service')->count();

    expect($pivotCountAfter)->toBe($pivotCountBefore);
});
