<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Http\Requests\Feedback\StoreFeedbackRequest;
use App\Models\Appointment;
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

    public function visitorIndex(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user?->hasRole(RoleName::REGISTERED_VISITOR->value), 403);
        abort_unless($user->visitor !== null, 403);

        $feedback = Feedback::query()
            ->with([
                'visit.visitor:id,name',
                'visit.service:id,name',
                'appointment.visitor:id,name',
                'appointment.service:id,name',
            ])
            ->where(function ($query) use ($user) {
                $query->whereHas('visit', fn ($visitQuery) => $visitQuery->where('visitor_id', $user->visitor->id))
                    ->orWhereHas('appointment', fn ($appointmentQuery) => $appointmentQuery->where('visitor_id', $user->visitor->id));
            })
            ->orderByDesc('submitted_at')
            ->paginate(10)
            ->withQueryString();
        $feedback->getCollection()->each(function (Feedback $item): void {
            $item->visit?->makeHidden(['staff_id', 'team_id', 'assigned_by', 'assigned_at']);
            $item->appointment?->makeHidden(['staff_id', 'original_staff_id', 'team_id', 'assigned_by', 'assigned_at']);
        });

        return Inertia::render('feedback/visitor/index', [
            'feedback' => $feedback,
            'eligibleVisits' => $this->feedbackService->eligibleVisits($user->visitor),
            'eligibleAppointments' => $this->feedbackService->eligibleAppointments($user->visitor),
            'filters' => [],
        ]);
    }

    public function visitorShow(Request $request, Feedback $feedback): Response
    {
        $user = $request->user();
        abort_unless($user?->hasRole(RoleName::REGISTERED_VISITOR->value), 403);
        abort_unless($user->visitor !== null, 403);

        $ownsFeedback = $feedback->visit()->where('visitor_id', $user->visitor->id)->exists()
            || $feedback->appointment()->where('visitor_id', $user->visitor->id)->exists();
        abort_unless($ownsFeedback, 403);

        $feedback->load([
            'visit.visitor',
            'visit.service',
            'appointment.visitor',
            'appointment.service',
        ]);

        $feedback->visit?->makeHidden(['staff_id', 'team_id', 'assigned_by', 'assigned_at']);
        $feedback->appointment?->makeHidden(['staff_id', 'original_staff_id', 'team_id', 'assigned_by', 'assigned_at']);

        return Inertia::render('feedback/visitor/show', [
            'feedback' => $feedback,
        ]);
    }

    public function store(StoreFeedbackRequest $request, Visit $visit): RedirectResponse
    {
        try {
            $this->feedbackService->submit(
                $visit,
                (int) $request->validated('rating'),
                $request->validated('comment'),
                $request->user(),
            );
        } catch (\InvalidArgumentException $exception) {
            return redirect()->back()->with('error', $exception->getMessage());
        }

        return redirect()->back()->with('success', 'Feedback berhasil dikirim. Terima kasih!');
    }

    public function storeAppointment(StoreFeedbackRequest $request, Appointment $appointment): RedirectResponse
    {
        try {
            $this->feedbackService->submitAppointment(
                $appointment,
                (int) $request->validated('rating'),
                $request->validated('comment'),
                $request->user(),
            );
        } catch (\InvalidArgumentException $exception) {
            return redirect()->back()->with('error', $exception->getMessage());
        }

        return redirect()->back()->with('success', 'Feedback berhasil dikirim. Terima kasih!');
    }
}
