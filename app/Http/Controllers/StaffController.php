<?php

namespace App\Http\Controllers;

use App\Http\Requests\Staff\AssignServiceRequest;
use App\Http\Requests\Staff\StoreStaffRequest;
use App\Http\Requests\Staff\UpdateStaffRequest;
use App\Models\Position;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Services\StaffAssignmentService;
use App\Services\StaffService;
use App\Services\TeamManagementService;
use Illuminate\Http\JsonResponse;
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

        $filters = $request->only(['search', 'position_id', 'sort_by', 'sort_direction', 'is_active']);
        $staff = $this->staffService->list($filters, 10);

        $staff->through(function (Staff $member): array {
            $resolvedEmail = $member->resolveEmail();

            $teams = $member->activeTeams->map(fn ($team) => [
                'code' => $team->code,
                'name' => $team->name,
                'services' => $team->activeServices->map(fn ($srv) => [
                    'code' => $srv->code,
                    'name' => $srv->name,
                ])->values()->all(),
            ])->values()->all();

            $activeTeams = $member->activeTeams->map(fn ($team) => [
                'id' => $team->id,
                'code' => $team->code,
                'name' => $team->name,
                'services' => $team->activeServices->map(fn ($srv) => [
                    'id' => $srv->id,
                    'code' => $srv->code,
                    'name' => $srv->name,
                ])->values()->all(),
            ])->values()->all();

            return [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'phone' => $member->phone,
                'is_active' => (bool) $member->is_active,
                'position_id' => $member->position_id,
                'position' => $member->position ? [
                    'id' => $member->position->id,
                    'name' => $member->position->name,
                ] : null,
                'user' => $member->user ? [
                    'id' => $member->user->id,
                    'name' => $member->user->name,
                    'email' => $member->user->email,
                ] : null,
                'has_user' => (bool) $member->user_id,
                'resolved_email' => $resolvedEmail,
                'calendar_ready' => (bool) $resolvedEmail,
                'teams' => $teams,
                'active_teams' => $activeTeams,
                'created_at' => $member->created_at?->toISOString(),
            ];
        });

        $summary = [
            'total_staff' => Staff::count(),
            'active_staff' => Staff::where('is_active', true)->count(),
            'connected_accounts' => Staff::whereNotNull('user_id')->count(),
            'total_teams' => Team::where('is_active', true)->count(),
        ];

        return Inertia::render('staff/index', [
            'positions' => Position::active()->orderBy('name')->get(['id', 'name']),
            'staff' => $staff,
            'summary' => $summary,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'position_id' => $filters['position_id'] ?? '',
                'sort_by' => $filters['sort_by'] ?? 'name',
                'sort_direction' => $filters['sort_direction'] ?? 'asc',
                'is_active' => $filters['is_active'] ?? '',
            ],
            'can' => [
                'create' => $request->user()?->can('create', Staff::class) ?? false,
                'update' => $request->user()?->can('create', Staff::class) ?? false,
                'delete' => $request->user()?->can('create', Staff::class) ?? false,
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
            'positions' => Position::active()->orderBy('name')->get(['id', 'name']),
            'teams' => Team::active()->with(['activeServices:id,code,name'])->orderBy('name')->get(['id', 'code', 'name']),
            'services' => Service::active()->orderBy('name')->get(['id', 'code', 'name']),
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

        $staff->load([
            'position',
            'user',
            'services',
            'activeTeams:id,code,name',
            'activeTeams.activeServices:id,code,name',
        ]);

        $teams = $staff->activeTeams->map(fn ($team) => [
            'id' => $team->id,
            'code' => $team->code,
            'name' => $team->name,
            'services' => $team->activeServices->map(fn ($srv) => [
                'id' => $srv->id,
                'code' => $srv->code,
                'name' => $srv->name,
            ])->values()->all(),
        ])->values()->all();

        return Inertia::render('staff/show', [
            'staff' => array_merge($staff->toArray(), [
                'teams' => $teams,
                'active_teams' => $teams,
            ]),
            'availableTeams' => Team::active()->with(['activeServices:id,code,name'])->orderBy('name')->get(['id', 'code', 'name']),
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

        $staff->load([
            'position',
            'activeTeams:id,code,name',
            'activeTeams.activeServices:id,code,name',
        ]);

        $teams = $staff->activeTeams->map(fn ($team) => [
            'id' => $team->id,
            'code' => $team->code,
            'name' => $team->name,
            'services' => $team->activeServices->map(fn ($srv) => [
                'id' => $srv->id,
                'code' => $srv->code,
                'name' => $srv->name,
            ])->values()->all(),
        ])->values()->all();

        return Inertia::render('staff/edit', [
            'staff' => array_merge($staff->toArray(), [
                'teams' => $teams,
                'active_teams' => $teams,
            ]),
            'positions' => Position::active()->orderBy('name')->get(['id', 'name']),
            'teams' => Team::active()->with(['activeServices:id,code,name'])->orderBy('name')->get(['id', 'code', 'name']),
            'services' => Service::active()->orderBy('name')->get(['id', 'code', 'name']),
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

    /**
     * Assign team memberships to a staff member.
     */
    public function assignTeams(Request $request, Staff $staff): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $staff);

        $validated = $request->validate([
            'team_ids' => ['required', 'array', 'min:1'],
            'team_ids.*' => ['required', 'string', 'exists:teams,id'],
        ]);

        $teamManagement = app(TeamManagementService::class);
        foreach ($validated['team_ids'] as $teamId) {
            $team = Team::findOrFail($teamId);
            $teamManagement->addMember($team, $staff);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Unit kerja untuk {$staff->name} berhasil disimpan.",
                'staff' => $staff->fresh(['activeTeams']),
            ]);
        }

        return redirect()
            ->back()
            ->with('success', "Unit kerja untuk {$staff->name} berhasil disimpan.");
    }

    /**
     * Remove team membership from a staff member.
     */
    public function removeTeam(Request $request, Staff $staff, Team $team): RedirectResponse
    {
        $this->authorize('update', $staff);

        $teamManagement = app(TeamManagementService::class);
        $teamManagement->deactivateMember($team, $staff);

        return redirect()
            ->back()
            ->with('success', "Unit kerja {$team->name} berhasil dinonaktifkan dari pegawai.");
    }
}
