<?php

namespace App\Http\Controllers;

use App\Http\Requests\Service\StoreServiceRequest;
use App\Http\Requests\Service\UpdateServiceRequest;
use App\Models\Service;
use App\Services\ServiceManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ServiceController extends Controller
{
    public function __construct(
        protected ServiceManagementService $serviceManagementService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Service::class);

        $filters = $request->only(['search', 'sort_by', 'sort_direction', 'is_active']);
        $services = $this->serviceManagementService->list($filters, 10);

        $services->through(function (Service $service): array {
            $ownerTeam = $service->activeTeams->firstWhere('id', $service->owner_team_id);

            return [
                'id' => $service->id,
                'code' => $service->code,
                'name' => $service->name,
                'description' => $service->description,
                'queue_prefix' => $service->queue_prefix,
                'workflow_type' => $service->workflow_type?->value ?? 'general',
                'default_duration_minutes' => $service->default_duration_minutes,
                'is_active' => (bool) $service->is_active,
                'is_leadership' => $service->isLeadershipCorrespondence(),
                'owner_team' => $ownerTeam ? [
                    'id' => $ownerTeam->id,
                    'code' => $ownerTeam->code,
                    'name' => $ownerTeam->name,
                    'staff_count' => $ownerTeam->activeStaff->count(),
                    'staff' => $ownerTeam->activeStaff->map(fn ($staff) => [
                        'id' => $staff->id,
                        'name' => $staff->name,
                        'email' => $staff->email,
                    ])->values()->all(),
                ] : null,
                'supporting_teams' => $service->activeTeams->map(fn ($team) => [
                    'id' => $team->id,
                    'code' => $team->code,
                    'name' => $team->name,
                ])->values()->all(),
                'created_at' => $service->created_at?->toISOString(),
            ];
        });

        $summary = [
            'total_services' => Service::count(),
            'active_services' => Service::where('is_active', true)->count(),
            'services_with_owner' => Service::whereHas('ownerTeam')->count(),
            'total_owner_teams' => Service::whereNotNull('owner_team_id')->distinct()->count('owner_team_id'),
        ];

        return Inertia::render('services/index', [
            'services' => $services,
            'summary' => $summary,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'sort_by' => $filters['sort_by'] ?? 'name',
                'sort_direction' => $filters['sort_direction'] ?? 'asc',
                'is_active' => $filters['is_active'] ?? '',
            ],
            'can' => [
                'create' => $request->user()?->can('create', Service::class) ?? false,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): Response
    {
        $this->authorize('create', Service::class);

        return Inertia::render('services/create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreServiceRequest $request): RedirectResponse
    {
        $this->serviceManagementService->create($request->validated());

        return redirect()
            ->route('services.index')
            ->with('success', 'Layanan berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Service $service): Response
    {
        $this->authorize('view', $service);

        $service->load([
            'activeTeams' => function ($q) {
                $q->select('teams.id', 'teams.code', 'teams.name')
                    ->with([
                        'activeStaff' => function ($sq) {
                            $sq->select('staff.id', 'staff.name', 'staff.email', 'staff.position_id', 'staff.user_id')
                                ->with(['position:id,name', 'user:id,name,email']);
                        },
                    ]);
            },
        ]);

        return Inertia::render('services/show', [
            'service' => $service,
            'can' => [
                'update' => $request->user()?->can('update', $service) ?? false,
                'delete' => $request->user()?->can('delete', $service) ?? false,
            ],
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Service $service): Response
    {
        $this->authorize('update', $service);

        return Inertia::render('services/edit', [
            'service' => $service,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateServiceRequest $request, Service $service): RedirectResponse
    {
        $this->serviceManagementService->update($service, $request->validated());

        return redirect()
            ->route('services.index')
            ->with('success', 'Layanan berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Service $service): RedirectResponse
    {
        $this->authorize('delete', $service);

        $this->serviceManagementService->delete($service);

        return redirect()
            ->route('services.index')
            ->with('success', 'Layanan berhasil dihapus.');
    }
}
