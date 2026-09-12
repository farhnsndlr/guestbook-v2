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
     * Display the public feedback page for a visit or appointment by its unique token.
     */
    public function show(string $token): Response
    {
        $visit = $this->feedbackService->findByToken($token);
        $appointment = $visit ? null : $this->feedbackService->findAppointmentByToken($token);

        if (! $visit && ! $appointment) {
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

        if ($appointment) {
            $appointment->load(['service:id,code,name', 'staff:id,name', 'feedback']);

            $status = 'ready';
            if ($appointment->status !== 'Completed') {
                $status = 'not_completed';
            } elseif ($appointment->feedback !== null) {
                $status = 'already_submitted';
            }

            $completedAtFormatted = $appointment->completed_at
                ? $appointment->completed_at->setTimezone('Asia/Jakarta')->translatedFormat('l, d F Y · H:i').' WIB'
                : ($appointment->scheduled_at ? $appointment->scheduled_at->setTimezone('Asia/Jakarta')->translatedFormat('l, d F Y · H:i').' WIB' : null);

            return Inertia::render('public/feedback', [
                'token' => $token,
                'status' => $status,
                'visit' => [
                    'activity_type' => 'Janji Temu',
                    'service_name' => $appointment->service?->name ?? 'Layanan Ditdaya',
                    'staff_name' => $appointment->staff?->name ?? 'Petugas Ditdaya',
                    'completed_at_formatted' => $completedAtFormatted,
                    'visit_status' => $appointment->status,
                ],
                'existingFeedback' => $appointment->feedback ? [
                    'rating' => $appointment->feedback->rating,
                    'comment' => $appointment->feedback->comment,
                    'submitted_at_formatted' => $appointment->feedback->submitted_at
                        ? $appointment->feedback->submitted_at->setTimezone('Asia/Jakarta')->translatedFormat('d F Y, H:i').' WIB'
                        : null,
                ] : null,
            ]);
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
                'activity_type' => 'Kunjungan Langsung',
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
        $appointment = $visit ? null : $this->feedbackService->findAppointmentByToken($token);

        if (! $visit && ! $appointment) {
            abort(404, 'Tautan feedback tidak valid atau tidak ditemukan.');
        }

        if ($appointment) {
            if ($appointment->status !== 'Completed') {
                return redirect()->route('public.feedback.show', $token)
                    ->with('error', 'Feedback hanya dapat diberikan untuk janji temu yang telah selesai.');
            }

            if ($appointment->feedback()->exists()) {
                return redirect()->route('public.feedback.show', $token)
                    ->with('error', 'Feedback sudah pernah dikirim untuk janji temu ini.');
            }

            try {
                $this->feedbackService->submitAppointment(
                    $appointment,
                    (int) $request->validated('rating'),
                    $request->validated('comment'),
                );
            } catch (\InvalidArgumentException $e) {
                return redirect()->back()->withInput()->with('error', $e->getMessage());
            }

            return redirect()->route('public.feedback.show', $token)
                ->with('success', 'Terima kasih atas masukan Anda. Feedback Anda sangat berarti untuk membantu kami meningkatkan kualitas layanan.');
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
