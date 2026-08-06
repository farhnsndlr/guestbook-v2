<?php

namespace App\Http\Controllers;

use App\Http\Requests\Appointment\StoreAppointmentRequest;
use App\Http\Requests\Appointment\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Visitor;
use App\Services\AppointmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    public function __construct(
        protected AppointmentService $appointmentService,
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

        $appointment->load(['visitor', 'staff', 'service']);

        return Inertia::render('appointments/show', [
            'appointment' => $appointment,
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
}
