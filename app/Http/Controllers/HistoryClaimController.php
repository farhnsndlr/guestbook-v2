<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReviewHistoryClaimRequest;
use App\Http\Requests\StoreHistoryClaimRequest;
use App\Models\Appointment;
use App\Models\HistoryClaim;
use App\Models\Visit;
use App\Services\VisitorHistoryLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HistoryClaimController extends Controller
{
    public function __construct(private VisitorHistoryLinkService $linkService) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', HistoryClaim::class);

        $claims = HistoryClaim::query()
            ->with(['user:id,name,email', 'service:id,name', 'reviewer:id,name'])
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('history/claims/index', ['claims' => $claims]);
    }

    public function store(StoreHistoryClaimRequest $request): RedirectResponse
    {
        $this->authorize('create', HistoryClaim::class);
        $data = $request->validated();

        HistoryClaim::query()->firstOrCreate([
            'user_id' => $request->user()->id,
            'visit_date' => $data['visit_date'],
            'service_id' => $data['service_id'],
            'queue_reference' => $data['queue_reference'] ?? null,
        ]);

        return back()->with('success', 'Permohonan diterima. Petugas akan memeriksa data tanpa mengungkapkan keberadaan riwayat.');
    }

    public function review(ReviewHistoryClaimRequest $request, HistoryClaim $historyClaim): RedirectResponse
    {
        $data = $request->validated();

        try {
            if ($data['decision'] === 'reject') {
                $this->linkService->reject($historyClaim, $request->user(), $data['reason']);
            } else {
                $meeting = $data['record_type'] === 'visit'
                    ? Visit::query()->findOrFail($data['record_id'])
                    : Appointment::query()->findOrFail($data['record_id']);
                $this->linkService->approve($historyClaim, $request->user(), $meeting, $data['reason']);
            }
        } catch (\InvalidArgumentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Permohonan klaim berhasil diproses.');
    }
}
