<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Exports\HistoryExport;
use App\Http\Requests\HistoryRequest;
use App\Models\Service;
use App\Models\Staff;
use App\Services\HistoryService;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HistoryController extends Controller
{
    public function __construct(private HistoryService $history) {}

    public function index(HistoryRequest $request): InertiaResponse
    {
        $filters = $request->validated();
        $user = $request->user();
        $isVisitor = $user->hasRole(RoleName::REGISTERED_VISITOR->value);
        $isStaff = $user->hasRole(RoleName::STAFF->value)
            && ! $user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);

        if ($isVisitor) {
            abort_unless($user->visitor !== null, 403);
        }

        return Inertia::render('history/index', [
            'history' => $this->history->paginate($user, $filters)->withQueryString(),
            'summary' => $this->history->summary($user, $filters),
            'filters' => $filters,
            'services' => Service::active()->orderBy('name')->get(['id', 'name']),
            ...($isVisitor ? [] : ['staff' => $isStaff ? [] : Staff::active()->orderBy('name')->get(['id', 'name'])]),
            'staffContext' => $isStaff ? $user->staff?->only(['id', 'name']) : null,
            'layout_variant' => $isVisitor ? 'visitor' : ($isStaff ? 'staff' : ($user->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin')),
        ]);
    }

    public function export(HistoryRequest $request): BinaryFileResponse|Response
    {
        $filters = $request->validated();
        $period = $filters['period'] ?? 'all';
        $suffix = $period === 'custom'
            ? $filters['start_date'].'_sampai_'.$filters['end_date']
            : ($period === 'today' ? now('Asia/Jakarta')->toDateString() : $period);

        return Excel::download(
            new HistoryExport(
                $this->history->exportRows($request->user(), $filters),
                $suffix,
                $request->user()->hasRole(RoleName::REGISTERED_VISITOR->value),
            ),
            "Riwayat_{$suffix}.xlsx",
        );
    }
}
