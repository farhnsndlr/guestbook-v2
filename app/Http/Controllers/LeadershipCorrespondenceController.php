<?php

namespace App\Http\Controllers;

use App\Exports\ArraySheet;
use App\Http\Requests\LeadershipCorrespondence\IndexLeadershipCorrespondenceRequest;
use App\Http\Requests\LeadershipCorrespondence\LeadershipCorrespondenceActionRequest;
use App\Models\LeadershipCorrespondence;
use App\Services\LeadershipCorrespondenceService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LeadershipCorrespondenceController extends Controller
{
    public function __construct(private LeadershipCorrespondenceService $service) {}

    public function index(IndexLeadershipCorrespondenceRequest $request): Response
    {
        $filters = $request->validated();
        $records = $this->query($filters)->latest('submitted_at')->paginate(15)->withQueryString();

        return Inertia::render('leadership-correspondences/index', ['correspondences' => $records, 'filters' => $filters]);
    }

    public function show(LeadershipCorrespondence $leadershipCorrespondence): Response
    {
        $this->authorize('view', $leadershipCorrespondence);
        $leadershipCorrespondence->load(['visit.visitor', 'visit.service', 'appointment.visitor', 'appointment.service', 'logs.actor:id,name']);

        return Inertia::render('leadership-correspondences/show', ['correspondence' => $leadershipCorrespondence]);
    }

    public function export(IndexLeadershipCorrespondenceRequest $request): BinaryFileResponse
    {
        $this->authorize('export', LeadershipCorrespondence::class);
        $rows = [['Reference', 'Workflow', 'Status', 'Result']];
        foreach ($this->query($request->validated())->get() as $record) {
            $subject = $record->subject();
            $rows[] = [strtoupper(substr($subject->id, 0, 8)), $subject->service->workflow_type->value, $record->status->value, $record->response];
        }

        return Excel::download(new ArraySheet('Correspondence', $rows), 'Leadership_Correspondence.xlsx');
    }

    public function verify(LeadershipCorrespondenceActionRequest $request, string $subject, LeadershipCorrespondence $leadershipCorrespondence): RedirectResponse
    {
        $this->service->verify($leadershipCorrespondence, $request->user());

        return back()->with('success', 'Status korespondensi pimpinan diperbarui.');
    }

    public function approve(LeadershipCorrespondenceActionRequest $request, string $subject, LeadershipCorrespondence $leadershipCorrespondence): RedirectResponse
    {
        $this->service->approve($leadershipCorrespondence, $request->user());

        return back()->with('success', 'Status korespondensi pimpinan diperbarui.');
    }

    public function reject(LeadershipCorrespondenceActionRequest $request, string $subject, LeadershipCorrespondence $leadershipCorrespondence): RedirectResponse
    {
        $this->service->reject($leadershipCorrespondence, $request->user(), $request->validated('reason'));

        return back()->with('success', 'Status korespondensi pimpinan diperbarui.');
    }

    public function requestRevision(LeadershipCorrespondenceActionRequest $request, string $subject, LeadershipCorrespondence $leadershipCorrespondence): RedirectResponse
    {
        $this->service->requestRevision($leadershipCorrespondence, $request->user(), $request->validated('reason'), $request->validated('public_notes'));

        return back()->with('success', 'Status korespondensi pimpinan diperbarui.');
    }

    public function forwardToLeadership(LeadershipCorrespondenceActionRequest $request, string $subject, LeadershipCorrespondence $leadershipCorrespondence): RedirectResponse
    {
        $this->service->forwardToLeadership($leadershipCorrespondence, $request->user());

        return back()->with('success', 'Status korespondensi pimpinan diperbarui.');
    }

    public function recordResponse(LeadershipCorrespondenceActionRequest $request, string $subject, LeadershipCorrespondence $leadershipCorrespondence): RedirectResponse
    {
        $this->service->recordResponse($leadershipCorrespondence, $request->user(), $request->validated('response'));

        return back()->with('success', 'Status korespondensi pimpinan diperbarui.');
    }

    public function complete(LeadershipCorrespondenceActionRequest $request, string $subject, LeadershipCorrespondence $leadershipCorrespondence): RedirectResponse
    {
        $this->service->complete($leadershipCorrespondence, $request->user());

        return back()->with('success', 'Status korespondensi pimpinan diperbarui.');
    }

    /** @param array<string, mixed> $filters */
    private function query(array $filters)
    {
        return LeadershipCorrespondence::query()
            ->with(['visit.visitor:id,name', 'visit.service:id,name,workflow_type', 'appointment.visitor:id,name', 'appointment.service:id,name,workflow_type'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(function ($query) use ($search): void {
                $query->whereHas('visit.visitor', fn ($query) => $query->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('appointment.visitor', fn ($query) => $query->where('name', 'like', "%{$search}%"));
            }));
    }
}
