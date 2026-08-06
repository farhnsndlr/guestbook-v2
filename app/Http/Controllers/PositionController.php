<?php

namespace App\Http\Controllers;

use App\Http\Requests\Position\StorePositionRequest;
use App\Http\Requests\Position\UpdatePositionRequest;
use App\Models\Position;
use App\Services\PositionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PositionController extends Controller
{
    public function __construct(
        protected PositionService $positionService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Position::class);

        $filters = $request->only(['search', 'sort_by', 'sort_direction', 'is_active']);
        $positions = $this->positionService->list($filters, 10);

        return Inertia::render('positions/index', [
            'positions' => $positions,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'sort_by' => $filters['sort_by'] ?? 'name',
                'sort_direction' => $filters['sort_direction'] ?? 'asc',
                'is_active' => $filters['is_active'] ?? '',
            ],
            'can' => [
                'create' => $request->user()?->can('create', Position::class) ?? false,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): Response
    {
        $this->authorize('create', Position::class);

        return Inertia::render('positions/create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StorePositionRequest $request): RedirectResponse
    {
        $this->positionService->create($request->validated());

        return redirect()
            ->route('positions.index')
            ->with('success', 'Position created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Position $position): Response
    {
        $this->authorize('view', $position);

        return Inertia::render('positions/show', [
            'position' => $position,
            'can' => [
                'update' => $request->user()?->can('update', $position) ?? false,
                'delete' => $request->user()?->can('delete', $position) ?? false,
            ],
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Position $position): Response
    {
        $this->authorize('update', $position);

        return Inertia::render('positions/edit', [
            'position' => $position,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdatePositionRequest $request, Position $position): RedirectResponse
    {
        $this->positionService->update($position, $request->validated());

        return redirect()
            ->route('positions.index')
            ->with('success', 'Position updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Position $position): RedirectResponse
    {
        $this->authorize('delete', $position);

        $this->positionService->delete($position);

        return redirect()
            ->route('positions.index')
            ->with('success', 'Position deleted successfully.');
    }
}
