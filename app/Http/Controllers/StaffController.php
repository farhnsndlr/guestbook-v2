<?php

namespace App\Http\Controllers;

use App\Http\Requests\Staff\AssignServiceRequest;
use App\Http\Requests\Staff\StoreStaffRequest;
use App\Http\Requests\Staff\UpdateStaffRequest;
use App\Models\Position;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\WorkUnit;
use App\Services\StaffAssignmentService;
use App\Services\StaffService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    public function __construct(
        protected StaffService $staffService,
        protected StaffAssignmentService $assignmentService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Staff::class);

        $filters = $request->only(['search', 'work_unit_id', 'team_id', 'sort_by', 'sort_direction', 'is_active']);
        $staff = $this->staffService->list($filters, 10);

        return Inertia::render('staff/index', [
            'workUnits' => WorkUnit::active()->orderBy('name')->get(['id', 'code', 'name']),
            'teams' => Team::active()->orderBy('name')->get(['id', 'code', 'name']),
            'staff' => $staff,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'work_unit_id' => $filters['work_unit_id'] ?? '',
                'team_id' => $filters['team_id'] ?? '',
                'sort_by' => $filters['sort_by'] ?? 'name',
                'sort_direction' => $filters['sort_direction'] ?? 'asc',
                'is_active' => $filters['is_active'] ?? '',
            ],
            'can' => [
                'create' => $request->user()?->can('create', Staff::class) ?? false,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): Response
    {
        $this->authorize('create', Staff::class);

        return Inertia::render('staff/create', [
            'workUnits' => WorkUnit::active()->orderBy('name')->get(['id', 'code', 'name']),
            'teams' => Team::active()->orderBy('name')->get(['id', 'code', 'name']),
            'positions' => Position::active()->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreStaffRequest $request): RedirectResponse
    {
        $this->staffService->create($request->validated());

        return redirect()
            ->route('staff.index')
            ->with('success', 'Pegawai berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Staff $staff): Response
    {
        $this->authorize('view', $staff);

        $staff->load(['workUnit', 'team', 'position', 'user', 'services']);

        return Inertia::render('staff/show', [
            'staff' => $staff,
            'availableServices' => Service::active()->orderBy('name')->get(['id', 'code', 'name']),
            'can' => [
                'update' => $request->user()?->can('update', $staff) ?? false,
                'delete' => $request->user()?->can('delete', $staff) ?? false,
            ],
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Staff $staff): Response
    {
        $this->authorize('update', $staff);

        return Inertia::render('staff/edit', [
            'staff' => $staff,
            'workUnits' => WorkUnit::active()->orderBy('name')->get(['id', 'code', 'name']),
            'teams' => Team::active()->orderBy('name')->get(['id', 'code', 'name']),
            'positions' => Position::active()->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateStaffRequest $request, Staff $staff): RedirectResponse
    {
        $this->staffService->update($staff, $request->validated());

        return redirect()
            ->route('staff.index')
            ->with('success', 'Pegawai berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Staff $staff): RedirectResponse
    {
        $this->authorize('delete', $staff);

        $this->staffService->delete($staff);

        return redirect()
            ->route('staff.index')
            ->with('success', 'Pegawai berhasil dihapus.');
    }

    /**
     * Assign a service to a staff member.
     */
    public function assignService(AssignServiceRequest $request, Staff $staff): RedirectResponse
    {
        try {
            $this->assignmentService->assign($staff, $request->validated('service_id'));
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->back()
            ->with('success', 'Layanan berhasil ditambahkan.');
    }

    /**
     * Remove a service assignment from a staff member.
     */
    public function removeService(Request $request, Staff $staff, Service $service): RedirectResponse
    {
        $this->authorize('update', $staff);

        $this->assignmentService->remove($staff, $service->id);

        return redirect()
            ->back()
            ->with('success', 'Layanan berhasil dihapus.');
    }
}
