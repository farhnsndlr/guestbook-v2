<?php

namespace App\Http\Controllers;

use App\Http\Requests\Team\StoreTeamRequest;
use App\Http\Requests\Team\UpdateTeamRequest;
use App\Models\Team;
use App\Models\WorkUnit;
use App\Services\TeamService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function __construct(
        protected TeamService $teamService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Team::class);

        $filters = $request->only(['search', 'work_unit_id', 'sort_by', 'sort_direction', 'is_active']);
        $teams = $this->teamService->list($filters, 10);

        return Inertia::render('teams/index', [
            'workUnits' => WorkUnit::active()->orderBy('name')->get(['id', 'code', 'name']),
            'teams' => $teams,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'work_unit_id' => $filters['work_unit_id'] ?? '',
                'sort_by' => $filters['sort_by'] ?? 'name',
                'sort_direction' => $filters['sort_direction'] ?? 'asc',
                'is_active' => $filters['is_active'] ?? '',
            ],
            'can' => [
                'create' => $request->user()?->can('create', Team::class) ?? false,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): Response
    {
        $this->authorize('create', Team::class);

        return Inertia::render('teams/create', [
            'workUnits' => WorkUnit::active()->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTeamRequest $request): RedirectResponse
    {
        $this->teamService->create($request->validated());

        return redirect()
            ->route('teams.index')
            ->with('success', 'Team created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Team $team): Response
    {
        $this->authorize('view', $team);

        $team->load('workUnit');

        return Inertia::render('teams/show', [
            'team' => $team,
            'can' => [
                'update' => $request->user()?->can('update', $team) ?? false,
                'delete' => $request->user()?->can('delete', $team) ?? false,
            ],
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Team $team): Response
    {
        $this->authorize('update', $team);

        return Inertia::render('teams/edit', [
            'team' => $team,
            'workUnits' => WorkUnit::active()->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTeamRequest $request, Team $team): RedirectResponse
    {
        $this->teamService->update($team, $request->validated());

        return redirect()
            ->route('teams.index')
            ->with('success', 'Team updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Team $team): RedirectResponse
    {
        $this->authorize('delete', $team);

        $this->teamService->delete($team);

        return redirect()
            ->route('teams.index')
            ->with('success', 'Team deleted successfully.');
    }
}
