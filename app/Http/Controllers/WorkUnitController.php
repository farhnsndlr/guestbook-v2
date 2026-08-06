<?php

namespace App\Http\Controllers;

use App\Http\Requests\WorkUnit\StoreWorkUnitRequest;
use App\Http\Requests\WorkUnit\UpdateWorkUnitRequest;
use App\Models\WorkUnit;
use App\Services\WorkUnitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkUnitController extends Controller
{
    public function __construct(
        protected WorkUnitService $workUnitService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', WorkUnit::class);

        $filters = $request->only(['search', 'sort_by', 'sort_direction', 'is_active']);
        $workUnits = $this->workUnitService->list($filters, 10);

        return Inertia::render('work-units/index', [
            'workUnits' => $workUnits,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'sort_by' => $filters['sort_by'] ?? 'name',
                'sort_direction' => $filters['sort_direction'] ?? 'asc',
                'is_active' => $filters['is_active'] ?? '',
            ],
            'can' => [
                'create' => $request->user()?->can('create', WorkUnit::class) ?? false,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): Response
    {
        $this->authorize('create', WorkUnit::class);

        return Inertia::render('work-units/create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreWorkUnitRequest $request): RedirectResponse
    {
        $this->workUnitService->create($request->validated());

        return redirect()
            ->route('work-units.index')
            ->with('success', 'Work Unit created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, WorkUnit $workUnit): Response
    {
        $this->authorize('view', $workUnit);

        return Inertia::render('work-units/show', [
            'workUnit' => $workUnit,
            'can' => [
                'update' => $request->user()?->can('update', $workUnit) ?? false,
                'delete' => $request->user()?->can('delete', $workUnit) ?? false,
            ],
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, WorkUnit $workUnit): Response
    {
        $this->authorize('update', $workUnit);

        return Inertia::render('work-units/edit', [
            'workUnit' => $workUnit,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateWorkUnitRequest $request, WorkUnit $workUnit): RedirectResponse
    {
        $this->workUnitService->update($workUnit, $request->validated());

        return redirect()
            ->route('work-units.index')
            ->with('success', 'Work Unit updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, WorkUnit $workUnit): RedirectResponse
    {
        $this->authorize('delete', $workUnit);

        $this->workUnitService->delete($workUnit);

        return redirect()
            ->route('work-units.index')
            ->with('success', 'Work Unit deleted successfully.');
    }
}
