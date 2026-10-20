<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateServiceOwnershipRequest;
use App\Models\Service;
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
                        'leader' => fn ($lq) => $lq->select('staff.id', 'staff.name', 'staff.email'),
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
            $ownerTeam = $teams->firstWhere('id', $service->owner_team_id);
            $supportingTeams = $teams->values();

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
                    'leader' => $ownerTeam->leader->first()?->only(['id', 'name', 'email']),
                    'staff_count' => $ownerTeam->activeStaff->count(),
                    'staff' => $ownerTeam->activeStaff->map->only(['id', 'name', 'email'])->values()->all(),
                ] : null,
                'supporting_teams' => $supportingTeams->map(fn (Team $t) => [
                    'id' => $t->id,
                    'code' => $t->code,
                    'name' => $t->name,
                    'leader' => $t->leader->first()?->only(['id', 'name', 'email']),
                ])->values()->all(),
            ];
        });

        $availableTeams = Team::query()->active()->with(['leader' => fn ($q) => $q->select('staff.id', 'staff.name', 'staff.email')])
            ->orderBy('name')->get(['id', 'code', 'name'])
            ->map(fn (Team $t) => [
                'id' => $t->id,
                'code' => $t->code,
                'name' => $t->name,
                'leader' => $t->leader->first()?->only(['id', 'name', 'email']),
            ]);

        return Inertia::render('service-ownership/index', [
            'services' => $services,
            'filters' => [
                'search' => $search ?? '',
            ],
            'availableTeams' => $availableTeams,
            'availableStaff' => [],
        ]);
    }

    /**
     * Update the owner team and handler teams for a service.
     */
    public function update(UpdateServiceOwnershipRequest $request, Service $service): RedirectResponse
    {
        $validated = $request->validated();
        $team = Team::findOrFail($validated['team_id']);
        $handlerTeamIds = $validated['handler_team_ids'] ?? null;

        try {
            $this->ownershipService->updateOwnership($service, $team, $request->user(), $handlerTeamIds);
        } catch (InvalidArgumentException $e) {
            $field = str_contains($e->getMessage(), 'pengampu') ? 'handler_team_ids' : 'team_id';
            throw ValidationException::withMessages([
                $field => $e->getMessage(),
                'team_id' => $e->getMessage(),
            ]);
        }

        return redirect()->back()->with('success', "Penanggung jawab layanan [{$service->name}] berhasil diperbarui.");
    }
}
