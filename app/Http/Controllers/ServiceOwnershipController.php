<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateServiceOwnershipRequest;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Services\ServiceOwnershipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class ServiceOwnershipController extends Controller
{
    public function __construct(
        protected ServiceOwnershipService $ownershipService,
    ) {}

    /**
     * Display the service ownership governance overview.
     */
    public function index(Request $request): Response
    {
        $this->authorize('services.ownership.manage');

        $search = $request->query('search');

        $services = Service::query()
            ->active()
            ->when($search, fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
            ->with([
                'activeTeams' => function ($query) {
                    $query->orderBy('name')->with([
                        'activeStaff' => fn ($sq) => $sq->orderBy('name')->select('staff.id', 'staff.name', 'staff.email', 'staff.position_id')->with('position:id,name'),
                    ]);
                },
            ])
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        // Transform collection to expose primary owner_team, staff_count, and staff list
        $services->getCollection()->transform(function (Service $service) {
            $teams = $service->activeTeams;
            $ownerTeam = $teams->first();
            $supportingTeams = $teams->slice(1)->values();

            return [
                'id' => $service->id,
                'code' => $service->code,
                'name' => $service->name,
                'workflow_type' => $service->workflow_type?->value,
                'queue_prefix' => $service->queue_prefix,
                'is_leadership' => $service->isLeadershipCorrespondence(),
                'owner_team' => $ownerTeam ? [
                    'id' => $ownerTeam->id,
                    'code' => $ownerTeam->code,
                    'name' => $ownerTeam->name,
                    'staff_count' => $ownerTeam->activeStaff->count(),
                    'staff' => $ownerTeam->activeStaff->map->only(['id', 'name', 'email'])->values()->all(),
                ] : null,
                'supporting_teams' => $supportingTeams->map(fn (Team $t) => [
                    'id' => $t->id,
                    'code' => $t->code,
                    'name' => $t->name,
                ])->values()->all(),
            ];
        });

        $availableTeams = Team::query()->active()->orderBy('name')->get(['id', 'code', 'name']);
        $availableStaff = Staff::query()->active()->orderBy('name')->get(['id', 'name', 'email']);

        return Inertia::render('service-ownership/index', [
            'services' => $services,
            'filters' => [
                'search' => $search ?? '',
            ],
            'availableTeams' => $availableTeams,
            'availableStaff' => $availableStaff,
        ]);
    }

    /**
     * Update the owner team and team staff for a service.
     */
    public function update(UpdateServiceOwnershipRequest $request, Service $service): RedirectResponse
    {
        $team = Team::findOrFail($request->validated('team_id'));
        $staffIds = $request->validated('staff_ids') ?? [];

        try {
            $this->ownershipService->assignOwnerTeam($service, $team, $request->user(), $staffIds);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'team_id' => $e->getMessage(),
            ]);
        }

        return redirect()->back()->with('success', "Penanggung jawab layanan [{$service->name}] berhasil diperbarui.");
    }
}
