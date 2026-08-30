<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Http\Requests\ServiceHour\UpdateServiceHoursRequest;
use App\Models\ServiceHour;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ServiceHourController extends Controller
{
    /**
     * Display the service hours configuration page.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ServiceHour::class);

        $user = $request->user();
        $layoutVariant = $user && $user->hasRole(RoleName::FRONT_OFFICE->value)
            ? 'front_office'
            : 'admin';

        $schedules = ServiceHour::ordered()->get();
        $summary = ServiceHour::getActiveScheduleSummary();
        $status = ServiceHour::checkIsOpen();

        return Inertia::render('service-hours/index', [
            'schedules' => $schedules,
            'summary' => $summary,
            'currentStatus' => $status,
            'layout_variant' => $layoutVariant,
        ]);
    }

    /**
     * Update all 7 days of service hours configuration.
     */
    public function update(UpdateServiceHoursRequest $request): RedirectResponse
    {
        Gate::authorize('update', ServiceHour::class);

        $schedulesData = $request->validated()['schedules'];

        DB::transaction(function () use ($schedulesData) {
            foreach ($schedulesData as $item) {
                ServiceHour::where('day_of_week', $item['day_of_week'])->update([
                    'is_active' => (bool) $item['is_active'],
                    'open_time' => $item['is_active'] ? ($item['open_time'] ?? '08:00') : ($item['open_time'] ?? '08:00'),
                    'close_time' => $item['is_active'] ? ($item['close_time'] ?? '16:00') : ($item['close_time'] ?? '16:00'),
                    'notes' => $item['notes'] ?? null,
                ]);
            }
        });

        return redirect()->back()->with('success', 'Pengaturan jadwal waktu layanan kunjungan langsung berhasil diperbarui.');
    }
}
