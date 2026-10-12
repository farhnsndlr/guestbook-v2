<?php

namespace App\Http\Controllers;

use App\Services\LeadershipServiceAvailabilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LeadershipServiceAvailabilityController extends Controller
{
    public function __construct(
        private readonly LeadershipServiceAvailabilityService $availabilityService,
    ) {}

    public function open(Request $request): RedirectResponse
    {
        return $this->activate($request);
    }

    public function close(Request $request): RedirectResponse
    {
        return $this->deactivate($request);
    }

    public function activate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'service_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $this->availabilityService->open(
            $request->user(),
            $validated['service_date'] ?? null,
        );

        return back()->with('success', 'Layanan Korespondensi Pimpinan berhasil dibuka.');
    }

    public function deactivate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'service_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $this->availabilityService->close(
            $request->user(),
            $validated['service_date'] ?? null,
        );

        return back()->with('success', 'Layanan Korespondensi Pimpinan berhasil ditutup.');
    }
}
