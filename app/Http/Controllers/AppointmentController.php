<?php

namespace App\Http\Controllers;

use App\Http\Requests\Appointment\StoreAppointmentRequest;
use App\Http\Requests\Appointment\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Visitor;
use App\Services\AppointmentService;
use App\Services\AppointmentWorkflowService;
use App\Services\AssignmentLetterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    public function __construct(
        protected AppointmentService $appointmentService,
        protected AppointmentWorkflowService $workflowService,
        protected AssignmentLetterService $letterService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Appointment::class);

        $filters = $request->only(['search', 'status', 'staff_id', 'sort_by', 'sort_direction']);
        $appointments = $this->appointmentService->list($filters, 10);

        return Inertia::render('appointments/index', [
            'appointments' => $appointments,
            'staff' => Staff::active()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? '',
                'staff_id' => $filters['staff_id'] ?? '',
                'sort_by' => $filters['sort_by'] ?? 'scheduled_at',
                'sort_direction' => $filters['sort_direction'] ?? 'asc',
            ],
            'can' => [
                'create' => $request->user()?->can('create', Appointment::class) ?? false,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): Response
    {
        $this->authorize('create', Appointment::class);

        return Inertia::render('appointments/create', [
            'visitors' => Visitor::active()->orderBy('name')->get(['id', 'name', 'phone']),
            'staff' => Staff::active()->with('services')->orderBy('name')->get(),
            'services' => Service::active()->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreAppointmentRequest $request): RedirectResponse
    {
        try {
            $this->appointmentService->create($request->validated());
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('appointments.index')
            ->with('success', 'Janji temu berhasil dibuat.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Appointment $appointment): Response
    {
        $this->authorize('view', $appointment);

        $appointment->load(['visitor', 'staff', 'service', 'logs.actor', 'assignmentLetter']);

        // Determine available transitions for the frontend
        $transitions = [
            'can_approve' => in_array($appointment->status, ['Pending'], true),
            'can_reject' => in_array($appointment->status, ['Pending'], true),
            'can_cancel' => in_array($appointment->status, ['Pending', 'Approved'], true),
            'can_reschedule' => in_array($appointment->status, ['Pending', 'Approved'], true),
            'can_no_show' => $appointment->status === 'Approved',
        ];

        return Inertia::render('appointments/show', [
            'appointment' => $appointment,
            'transitions' => $transitions,
            'can' => [
                'update' => $request->user()?->can('update', $appointment) ?? false,
                'delete' => $request->user()?->can('delete', $appointment) ?? false,
            ],
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Appointment $appointment): Response
    {
        $this->authorize('update', $appointment);

        return Inertia::render('appointments/edit', [
            'appointment' => $appointment,
            'staff' => Staff::active()->with('services')->orderBy('name')->get(),
            'services' => Service::active()->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        try {
            $this->appointmentService->update($appointment, $request->validated());
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('appointments.index')
            ->with('success', 'Janji temu berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('delete', $appointment);

        $this->appointmentService->delete($appointment);

        return redirect()
            ->route('appointments.index')
            ->with('success', 'Janji temu berhasil dihapus.');
    }

    /**
     * Approve the appointment.
     */
    public function approve(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('update', $appointment);

        try {
            $this->workflowService->approve($appointment, actor: $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Janji temu disetujui.');
    }

    /**
     * Reject the appointment.
     */
    public function reject(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('update', $appointment);

        $reason = $request->input('reason');
        if (empty($reason)) {
            return redirect()->back()->with('error', 'Alasan penolakan wajib diisi.');
        }

        try {
            $this->workflowService->reject($appointment, $reason, actor: $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Janji temu ditolak.');
    }

    /**
     * Cancel the appointment.
     */
    public function cancel(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('update', $appointment);

        try {
            $this->workflowService->cancel($appointment, $request->input('remarks'), actor: $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Janji temu dibatalkan.');
    }

    /**
     * Reschedule the appointment.
     */
    public function reschedule(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('update', $appointment);

        $newScheduledAt = $request->input('scheduled_at');
        if (empty($newScheduledAt)) {
            return redirect()->back()->with('error', 'Jadwal baru wajib diisi.');
        }

        try {
            $this->workflowService->reschedule($appointment, $newScheduledAt, $request->input('remarks'), actor: $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Janji temu dijadwal ulang.');
    }

    /**
     * Mark the appointment as No Show.
     */
    public function markNoShow(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('update', $appointment);

        try {
            $this->workflowService->markNoShow($appointment, $request->input('remarks'), actor: $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Janji temu ditandai sebagai No Show.');
    }

    /**
     * Upload assignment letter for the appointment.
     */
    public function uploadLetter(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('update', $appointment);

        $request->validate([
            'letter' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        try {
            $this->letterService->upload($appointment, $request->file('letter'));
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Surat tugas berhasil diunggah.');
    }

    /**
     * Delete assignment letter from the appointment.
     */
    public function deleteLetter(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('update', $appointment);

        $letter = $appointment->assignmentLetter;
        if (! $letter) {
            return redirect()->back()->with('error', 'Tidak ada surat tugas untuk dihapus.');
        }

        $this->letterService->delete($letter);

        return redirect()->back()->with('success', 'Surat tugas berhasil dihapus.');
    }
}
