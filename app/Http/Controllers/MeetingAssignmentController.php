<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Http\Requests\AssignMeetingRequest;
use App\Http\Requests\UnassignMeetingRequest;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\Visit;
use App\Services\AssignmentValidationService;
use App\Services\MeetingAssignmentService;
use App\Services\ServiceAvailabilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MeetingAssignmentController extends Controller
{
    public function __construct(private MeetingAssignmentService $assignments) {}

    public function visitOptions(Request $request, Visit $visit): JsonResponse
    {
        $this->authorize('assign', $visit);

        return response()->json($this->options($visit->service_id, $visit));
    }

    public function appointmentOptions(Request $request, Appointment $appointment): JsonResponse
    {
        $this->authorize('assign', $appointment);

        return response()->json($this->options($appointment->service_id));
    }

    public function assignVisit(AssignMeetingRequest $request, Visit $visit): RedirectResponse
    {
        return $this->assign($request, $visit);
    }

    public function assignAppointment(AssignMeetingRequest $request, Appointment $appointment): RedirectResponse
    {
        return $this->assign($request, $appointment);
    }

    public function unassignVisit(UnassignMeetingRequest $request, Visit $visit): RedirectResponse
    {
        return $this->unassign($request, $visit);
    }

    public function unassignAppointment(UnassignMeetingRequest $request, Appointment $appointment): RedirectResponse
    {
        return $this->unassign($request, $appointment);
    }

    private function assign(AssignMeetingRequest $request, Visit|Appointment $meeting): RedirectResponse
    {
        try {
            $staff = Staff::findOrFail($request->validated('staff_id'));
            $service = Service::findOrFail($meeting->service_id);
            $team = app(AssignmentValidationService::class)->eligibleTeam($service, $staff);

            $this->assignments->assign(
                $meeting,
                $team,
                $staff,
                $request->user(),
                $request->validated('reason'),
            );
        } catch (\InvalidArgumentException|\OverflowException $exception) {
            throw ValidationException::withMessages(['staff_id' => $exception->getMessage()]);
        }

        return back()->with('success', 'Penanggung jawab pertemuan berhasil ditetapkan.');
    }

    private function unassign(UnassignMeetingRequest $request, Visit|Appointment $meeting): RedirectResponse
    {
        try {
            $this->assignments->unassign($meeting, $request->user(), $request->validated('reason'));
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['reason' => $exception->getMessage()]);
        }

        return back()->with('success', 'Penanggung jawab pertemuan berhasil dilepas.');
    }

    private function options(string $serviceId, ?Visit $visit = null): array
    {
        $availability = app(ServiceAvailabilityService::class);
        $service = Service::find($serviceId);
        $isLeadership = $service && $service->isLeadershipCorrespondence();

        $teams = Team::query()->active()
            ->when($isLeadership, fn ($query) => $query->where('code', 'SEKPRI'))
            ->when(! $isLeadership && $visit !== null, fn ($query) => $query->whereKey($availability->getAvailableTeams($availability->visitOperationalDate($visit), $serviceId)->modelKeys()))
            ->whereHas('activeServices', fn ($query) => $query->whereKey($serviceId))
            ->with(['leader', 'activeStaff' => function ($query) use ($isLeadership) {
                $query->with('user:id,email')->orderBy('name')->select('staff.id', 'staff.name', 'staff.user_id', 'staff.email', 'staff.is_active', 'staff.deleted_at')
                    ->when($isLeadership, function ($sq) {
                        $sq->whereHas('user', fn ($uq) => $uq->role(RoleName::LEADERSHIP_SECRETARY->value));
                    });
            }])
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(fn (Team $team) => [
                'id' => $team->id,
                'code' => $team->code,
                'name' => $team->name,
                'leader_id' => $team->leader->first()?->id,
                'staff' => $team->activeStaff->filter(function (Staff $staff) use ($service): bool {
                    try {
                        return $service !== null && app(AssignmentValidationService::class)->eligibleTeam($service, $staff) !== null;
                    } catch (\InvalidArgumentException) {
                        return false;
                    }
                })->map->only(['id', 'name'])->values()->all(),
            ])->all();

        $owner = $service?->activeTeams()->whereKey($service->owner_team_id)->first();
        if (! $owner && $isLeadership) {
            $owner = $service?->activeTeams()->where('code', 'SEKPRI')->first();
        }
        $ownerTeam = $owner ? $owner->only(['id', 'code', 'name']) : null;
        $ownerOptions = is_array($teams) ? collect($teams)->firstWhere('id', $owner?->id) : null;
        $leaderId = is_array($ownerOptions) ? ($ownerOptions['leader_id'] ?? null) : null;
        $defaultStaffId = is_array($ownerOptions) && collect($ownerOptions['staff'] ?? [])->contains('id', $leaderId) ? $leaderId : null;

        $candidates = collect($teams)->flatMap(function (array $team): array {
            return collect($team['staff'])->map(fn (array $staff) => [
                'id' => $staff['id'],
                'name' => $staff['name'],
                'team_id' => $team['id'],
                'team_name' => $team['name'],
                'team_code' => $team['code'],
            ])->all();
        })->unique('id')->values()->all();

        return [
            'service' => $service ? [
                'id' => $service->id,
                'code' => $service->code,
                'name' => $service->name,
            ] : null,
            'owner_team' => $ownerTeam,
            'default_staff_id' => $defaultStaffId,
            'teams' => $teams,
            'candidates' => $candidates,
        ];
    }
}
