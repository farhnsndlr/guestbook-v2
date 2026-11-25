<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Http\Requests\Team\StoreTeamRequest;
use App\Http\Requests\Team\UpdateTeamRequest;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use App\Services\TeamManagementService;
use App\Services\TeamService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function __construct(protected TeamService $teamService, protected TeamManagementService $teamManagementService) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Team::class);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        if ($user->hasRole(RoleName::STAFF->value)) {
            $teams = $user->staff?->activeTeams()->with(['activeServices:id,name'])->get()->map(fn (Team $team): array => [
                'id' => $team->id, 'code' => $team->code, 'name' => $team->name, 'is_active' => $team->is_active,
                'is_leader' => (bool) $team->pivot?->is_leader,
                'services' => $team->activeServices->map->only(['id', 'name'])->values(),
            ]) ?? collect();

            return Inertia::render('teams/my-teams', ['teams' => $teams]);
        }

        $filters = $request->only(['search', 'sort_by', 'sort_direction', 'is_active']);
        $teams = $this->teamService->list($filters, 10)->through(fn (Team $team): array => [
            'id' => $team->id, 'code' => $team->code, 'name' => $team->name, 'description' => $team->description,
            'is_active' => $team->is_active, 'leader' => $team->leader->first()?->only(['id', 'name']),
            'active_members_count' => $team->active_members_count, 'active_services_count' => $team->active_services_count,
            'members' => $team->activeStaff->map->only(['id', 'name', 'email'])->values()->all(),
        ]);

        $summary = [
            'total_teams' => Team::count(),
            'active_teams' => Team::where('is_active', true)->count(),
            'total_members' => DB::table('team_memberships')->where('is_active', true)->count(),
        ];

        return Inertia::render('teams/index', [
            'teams' => $teams,
            'summary' => $summary,
            'filters' => ['search' => $filters['search'] ?? '', 'sort_by' => $filters['sort_by'] ?? 'name', 'sort_direction' => $filters['sort_direction'] ?? 'asc', 'is_active' => $filters['is_active'] ?? ''],
            'can' => ['create' => $user->can('create', Team::class), 'update' => $user->hasRole(RoleName::ADMINISTRATOR->value)],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Team::class);

        return Inertia::render('teams/create', $this->options());
    }

    public function store(StoreTeamRequest $request): RedirectResponse
    {
        $this->teamManagementService->create($request->validated());

        return to_route('teams.index')->with('success', 'Tim berhasil ditambahkan.');
    }

    public function show(Request $request, Team $team): Response
    {
        $this->authorize('view', $team);
        $team->load(['memberships.staff:id,name,is_active', 'services:id,name,is_active', 'leader:id,name']);
        $isStaff = $request->user()?->hasRole(RoleName::STAFF->value) ?? false;

        return Inertia::render('teams/show', [
            'team' => [
                'id' => $team->id, 'code' => $team->code, 'name' => $team->name, 'description' => $team->description, 'is_active' => $team->is_active,
                'leader' => $team->leader->first()?->only(['id', 'name']),
                'memberships' => $isStaff ? [] : $team->memberships->map(fn ($membership): array => ['id' => $membership->id, 'is_active' => $membership->is_active, 'is_leader' => $membership->is_leader, 'joined_at' => $membership->joined_at, 'left_at' => $membership->left_at, 'staff' => $membership->staff->only(['id', 'name'])]),
                'services' => $team->services->map(fn (Service $service): array => ['id' => $service->id, 'name' => $service->name, 'is_active' => (bool) $service->pivot?->is_active]),
            ],
            'can' => ['update' => $request->user()?->can('update', $team) ?? false, 'delete' => $request->user()?->can('delete', $team) ?? false],
        ]);
    }

    public function edit(Team $team): Response
    {
        $this->authorize('update', $team);
        $team->load(['memberships', 'services']);

        return Inertia::render('teams/edit', [...$this->options(), 'team' => [
            'id' => $team->id, 'code' => $team->code, 'name' => $team->name, 'description' => $team->description, 'is_active' => $team->is_active,
            'staff_ids' => $team->memberships->where('is_active', true)->pluck('staff_id')->values(),
            'leader_staff_id' => $team->memberships->firstWhere(fn ($membership): bool => $membership->is_active && $membership->is_leader)?->staff_id,
            'service_ids' => $team->services->filter(fn (Service $service): bool => (bool) $service->pivot?->is_active)->pluck('id')->values(),
        ]]);
    }

    public function update(UpdateTeamRequest $request, Team $team): RedirectResponse
    {
        $this->teamManagementService->update($team, $request->validated());

        return to_route('teams.index')->with('success', 'Tim berhasil diperbarui.');
    }

    public function destroy(Request $request, Team $team): RedirectResponse
    {
        $this->authorize('delete', $team);
        $this->teamService->delete($team);

        return to_route('teams.index')->with('success', 'Tim berhasil dihapus.');
    }

    /** @return array{staff: mixed, services: mixed} */
    private function options(): array
    {
        return [
            'staff' => Staff::query()
                ->with(['position:id,name', 'activeTeams:id,code,name'])
                ->orderBy('name')
                ->get(['id', 'user_id', 'position_id', 'name', 'email', 'is_active'])
                ->map(fn (Staff $member): array => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'is_active' => (bool) $member->is_active,
                    'has_user' => $member->user_id !== null,
                    'position_name' => $member->position?->name,
                    'active_team_code' => $member->activeTeams->first()?->code,
                ]),
            'services' => Service::query()
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'is_active'])
                ->map->only(['id', 'code', 'name', 'is_active']),
        ];
    }
}
