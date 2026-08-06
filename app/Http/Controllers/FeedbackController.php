<?php

namespace App\Http\Controllers;

use App\Http\Requests\Feedback\StoreFeedbackRequest;
use App\Models\Feedback;
use App\Models\Visit;
use App\Services\FeedbackManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FeedbackController extends Controller
{
    public function __construct(
        protected FeedbackManagementService $feedbackService,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Feedback::class);

        $filters = $request->only(['search', 'sort_by', 'sort_direction']);
        $feedback = $this->feedbackService->list($filters, 10);

        return Inertia::render('feedback/index', [
            'feedback' => $feedback,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'sort_by' => $filters['sort_by'] ?? 'submitted_at',
                'sort_direction' => $filters['sort_direction'] ?? 'desc',
            ],
        ]);
    }

    public function show(Request $request, Feedback $feedback): Response
    {
        $this->authorize('view', $feedback);

        $feedback->load(['visit.visitor', 'visit.staff', 'visit.service']);

        return Inertia::render('feedback/show', [
            'feedback' => $feedback,
            'can' => [
                'delete' => $request->user()?->can('delete', $feedback) ?? false,
            ],
        ]);
    }

    /**
     * Submit feedback for a specific visit.
     */
    public function store(StoreFeedbackRequest $request, Visit $visit): RedirectResponse
    {
        try {
            $this->feedbackService->submit($visit, (int) $request->validated('rating'), $request->validated('comment'));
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
