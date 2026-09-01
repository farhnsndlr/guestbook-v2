<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Controllers\FeedbackController;
use App\Http\Requests\Feedback\StorePublicFeedbackRequest;
use App\Models\Feedback;
use App\Services\FeedbackManagementService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PublicFeedbackController extends Controller
{
    public function __construct(
        protected FeedbackManagementService $feedbackService,
    ) {}

    /**
     * Display the public feedback page for a visit by its unique token.
     */
    public function show(string $token): Response
    {
        $visit = $this->feedbackService->findByToken($token);

        if (! $visit) {
            // Check if this is an existing Feedback ID accessed by an authenticated user
            $feedback = Feedback::find($token);
            if ($feedback) {
                if (auth()->check()) {
                    return app(FeedbackController::class)->show(request(), $feedback);
                }

                abort(404, 'Tautan feedback tidak valid atau tidak ditemukan.');
            }

            abort(404, 'Tautan feedback tidak valid atau tidak ditemukan.');
        }

        $visit->load(['service:id,code,name', 'staff:id,name', 'feedback']);

        $status = 'ready';
        if ($visit->visit_status !== 'Completed') {
            $status = 'not_completed';
        } elseif ($visit->feedback !== null) {
            $status = 'already_submitted';
        }

        $completedAtFormatted = $visit->completed_at
            ? $visit->completed_at->setTimezone('Asia/Jakarta')->translatedFormat('l, d F Y · H:i').' WIB'
            : ($visit->created_at ? $visit->created_at->setTimezone('Asia/Jakarta')->translatedFormat('l, d F Y') : null);

        return Inertia::render('public/feedback', [
            'token' => $token,
            'status' => $status,
            'visit' => [
                'service_name' => $visit->service?->name ?? 'Layanan Ditdaya',
                'staff_name' => $visit->staff?->name ?? 'Petugas Ditdaya',
                'completed_at_formatted' => $completedAtFormatted,
                'visit_status' => $visit->visit_status,
            ],
            'existingFeedback' => $visit->feedback ? [
                'rating' => $visit->feedback->rating,
                'comment' => $visit->feedback->comment,
                'submitted_at_formatted' => $visit->feedback->submitted_at
                    ? $visit->feedback->submitted_at->setTimezone('Asia/Jakarta')->translatedFormat('d F Y, H:i').' WIB'
                    : null,
            ] : null,
        ]);
    }

    /**
     * Store public feedback from an unauthenticated visitor.
     */
    public function store(StorePublicFeedbackRequest $request, string $token): RedirectResponse
    {
        $visit = $this->feedbackService->findByToken($token);

        if (! $visit) {
            abort(404, 'Tautan feedback tidak valid atau tidak ditemukan.');
        }

        if ($visit->visit_status !== 'Completed') {
            return redirect()->route('public.feedback.show', $token)
                ->with('error', 'Feedback hanya dapat diberikan untuk kunjungan yang telah selesai.');
        }

        if ($visit->feedback()->exists()) {
            return redirect()->route('public.feedback.show', $token)
                ->with('error', 'Feedback sudah pernah dikirim untuk kunjungan ini.');
        }

        try {
            $this->feedbackService->submitPublic(
                $visit,
                (int) $request->validated('rating'),
                $request->validated('comment'),
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('public.feedback.show', $token)
            ->with('success', 'Terima kasih atas masukan Anda. Feedback Anda sangat berarti untuk membantu kami meningkatkan kualitas layanan.');
    }
}
