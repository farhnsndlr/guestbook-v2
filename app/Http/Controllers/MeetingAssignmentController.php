<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssignMeetingRequest;
use App\Http\Requests\UnassignMeetingRequest;
use App\Models\Appointment;
use App\Models\Staff;
use App\Models\Team;
use App\Models\Visit;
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
            $this->assignments->assign(
                $meeting,
                Team::findOrFail($request->validated('team_id')),
                Staff::findOrFail($request->validated('staff_id')),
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

        return Team::query()->active()
            ->when($visit !== null, fn ($query) => $query->whereKey($availability->getAvailableTeams($availability->visitOperationalDate($visit), $serviceId)->modelKeys()))
            ->whereHas('activeServices', fn ($query) => $query->whereKey($serviceId))
            ->with(['activeStaff' => fn ($query) => $query->orderBy('name')->select('staff.id', 'staff.name')])
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(fn (Team $team) => [
                'id' => $team->id,
                'code' => $team->code,
                'name' => $team->name,
                'staff' => $team->activeStaff->map->only(['id', 'name'])->all(),
            ])->all();
    }
}
