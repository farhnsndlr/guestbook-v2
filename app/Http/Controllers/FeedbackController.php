<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Exports\FeedbackExport;
use App\Http\Requests\Feedback\IndexFeedbackRequest;
use App\Http\Requests\Feedback\StoreFeedbackRequest;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Visit;
use App\Services\FeedbackManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FeedbackController extends Controller
{
    public function __construct(
        protected FeedbackManagementService $feedbackService,
    ) {}

    public function index(IndexFeedbackRequest $request): Response
    {
        $this->authorize('viewAny', Feedback::class);

        $user = $request->user();
        $filters = $request->safe()->only(['search', 'service_id', 'staff_id', 'rating', 'period', 'start_date', 'end_date', 'sort_by', 'sort_direction']);

        // Visitor-specific: scope to own feedback only.
        // An RV without a linked Visitor profile is denied — never a global fallback.
        if ($user && $user->hasRole(RoleName::REGISTERED_VISITOR->value)) {
            abort_unless($user->visitor !== null, 403);

            $feedback = Feedback::query()
                ->with([
                    'visit.visitor:id,name',
                    'visit.staff:id,name',
                    'visit.service:id,name',
                    'appointment.visitor:id,name',
                    'appointment.staff:id,name',
                    'appointment.service:id,name',
                ])
                ->where(function ($q) use ($user) {
                    $q->whereHas('visit', fn ($vq) => $vq->where('visitor_id', $user->visitor->id))
                        ->orWhereHas('appointment', fn ($aq) => $aq->where('visitor_id', $user->visitor->id));
                })
                ->orderBy('submitted_at', 'desc')
                ->paginate(10)
                ->withQueryString();

            $eligibleVisits = $this->feedbackService->eligibleVisits($user->visitor);
            $eligibleAppointments = $this->feedbackService->eligibleAppointments($user->visitor);

            return Inertia::render('feedback/visitor/index', [
                'feedback' => $feedback,
                'eligibleVisits' => $eligibleVisits,
                'eligibleAppointments' => $eligibleAppointments,
                'filters' => [
                    'search' => $filters['search'] ?? '',
                    'sort_by' => $filters['sort_by'] ?? 'submitted_at',
                    'sort_direction' => $filters['sort_direction'] ?? 'desc',
                ],
            ]);
        }

        // Staff see only feedback for visits assigned to their own Staff profile.
        // An unlinked Staff user matches nothing (empty scope), never global.
        // Non-Staff roles (Administrator, Front Office) are unscoped.
        if ($user && $user->hasRole(RoleName::STAFF->value) && ! $user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value])) {
            $filters['scope_staff_id'] = $user->staff?->id ?? 'none';
            unset($filters['staff_id']);
        }

        $feedback = $this->feedbackService->list($filters, 10);
        $dashboard = $this->feedbackService->dashboard($filters);

        return Inertia::render('feedback/index', [
            'feedback' => $feedback,
            'summary' => $dashboard['summary'],
            'servicePerformance' => $dashboard['services'],
            'staffPerformance' => $dashboard['staff'],
            'ratingDistribution' => $dashboard['ratings'],
            'filters' => [
                'search' => $filters['search'] ?? '',
                'sort_by' => $filters['sort_by'] ?? 'submitted_at',
                'sort_direction' => $filters['sort_direction'] ?? 'desc',
                'service_id' => $filters['service_id'] ?? '',
                'staff_id' => $filters['staff_id'] ?? '',
                'rating' => $filters['rating'] ?? '',
                'period' => $filters['period'] ?? 'all',
                'start_date' => $filters['start_date'] ?? '',
                'end_date' => $filters['end_date'] ?? '',
            ],
            'serviceOptions' => Service::query()->orderBy('name')->get(['id', 'name']),
            'staffOptions' => Staff::query()
                ->active()
                ->when($filters['service_id'] ?? null, fn ($query, string $serviceId) => $query->whereHas('services', fn ($serviceQuery) => $serviceQuery->whereKey($serviceId)))
                ->orderBy('name')
                ->get(['id', 'name']),
            'layout_variant' => $user?->hasRole(RoleName::STAFF->value) ? 'staff' : ($user?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin'),
            'can' => [
                // Delete is a per-model policy; a class-level answer would call
                // FeedbackPolicy::delete without a model. Answer it from the same
                // permission the policy checks, so the index hides Hapus for any
                // role the backend would reject (no role currently holds
                // FEEDBACK_DELETE).
                'delete' => $user?->hasPermissionTo(PermissionName::FEEDBACK_DELETE->value) ?? false,
            ],
        ]);
    }

    public function export(IndexFeedbackRequest $request): BinaryFileResponse
    {
        $filters = $request->safe()->only(['search', 'service_id', 'staff_id', 'rating', 'period', 'start_date', 'end_date']);
        $user = $request->user();
        if ($user->hasRole(RoleName::STAFF->value) && ! $user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value])) {
            $filters['scope_staff_id'] = $user->staff?->id ?? 'none';
            unset($filters['staff_id']);
        }
        $period = ($filters['period'] ?? 'all') === 'custom' ? "{$filters['start_date']} – {$filters['end_date']}" : ($filters['period'] ?? 'Semua Data');
        $filename = ($filters['period'] ?? 'all') === 'custom'
            ? "Feedback_{$filters['start_date']}_{$filters['end_date']}.xlsx"
            : 'Feedback_'.now('Asia/Jakarta')->toDateString().'.xlsx';

        return app(Excel::class)->download(new FeedbackExport($this->feedbackService->exportRows($filters), $period), $filename);
    }

    public function show(Request $request, Feedback $feedback): Response
    {
        $this->authorize('view', $feedback);

        $feedback->load([
            'visit.visitor',
            'visit.staff',
            'visit.service',
            'appointment.visitor',
            'appointment.staff',
            'appointment.service',
        ]);

        $user = $request->user();
        $page = ($user && $user->hasRole(RoleName::REGISTERED_VISITOR->value))
            ? 'feedback/visitor/show'
            : 'feedback/show';

        // The admin feedback/show page consumes can.delete; the visitor page
        // ignores it (RV deletion is denied by the backend). Shared payload is
        // left intact so both pages work.
        return Inertia::render($page, [
            'feedback' => $feedback,
            'can' => [
                'delete' => $user?->can('delete', $feedback) ?? false,
            ],
            'layout_variant' => $user?->hasRole(RoleName::STAFF->value) ? 'staff' : ($user?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin'),
        ]);
    }

    /**
     * Submit feedback for a specific visit.
     */
    public function store(StoreFeedbackRequest $request, Visit $visit): RedirectResponse
    {
        try {
            $this->feedbackService->submit(
                $visit,
                (int) $request->validated('rating'),
                $request->validated('comment'),
                $request->user(),
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Feedback berhasil dikirim. Terima kasih!');
    }

    /**
     * Submit feedback for a specific appointment.
     */
    public function storeAppointment(StoreFeedbackRequest $request, Appointment $appointment): RedirectResponse
    {
        try {
            $this->feedbackService->submitAppointment(
                $appointment,
                (int) $request->validated('rating'),
                $request->validated('comment'),
                $request->user(),
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Feedback berhasil dikirim. Terima kasih!');
    }

    public function destroy(Request $request, Feedback $feedback): RedirectResponse
    {
        $this->authorize('delete', $feedback);

        $this->feedbackService->delete($feedback);

        return redirect()->route('feedback.index')->with('success', 'Feedback berhasil dihapus.');
    }
}
