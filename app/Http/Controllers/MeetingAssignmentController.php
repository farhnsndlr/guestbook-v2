<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Http\Requests\AssignMeetingRequest;
use App\Http\Requests\UnassignMeetingRequest;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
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

        $operationalDate = app(ServiceAvailabilityService::class)->appointmentOperationalDate($appointment);

        return response()->json($this->options($appointment->service_id, null, $operationalDate));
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

    private function options(string $serviceId, ?Visit $visit = null, ?string $operationalDate = null): array
    {
        $availability = app(ServiceAvailabilityService::class);
        $service = Service::find($serviceId);
        $isLeadership = $service && $service->isLeadershipCorrespondence();

        $operationalDate = $operationalDate ?? ($visit !== null
            ? $availability->visitOperationalDate($visit)
            : $availability->operationalDate());

        $teams = Team::query()->active()
            ->when($isLeadership, fn ($query) => $query->where('code', 'SEKPRI'))
            ->when(! $isLeadership && $visit !== null, fn ($query) => $query->whereKey($availability->getAvailableTeams($operationalDate, $serviceId)->modelKeys()))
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
        $ownerAttendance = $owner?->attendances()
            ->where('attendance_date', $operationalDate)
            ->first();
        $ownerStatus = $ownerAttendance?->status ?? 'unrecorded';
        $ownerTeam = $owner ? [
            'id' => $owner->id,
            'code' => $owner->code,
            'name' => $owner->name,
            'status' => $ownerStatus,
        ] : null;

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

        $teamStatus = 'present';
        $emptyReason = null;

        if (empty($candidates)) {
            $handlerTeams = Team::query()->active()
                ->when($isLeadership, fn ($query) => $query->where('code', 'SEKPRI'))
                ->whereHas('activeServices', fn ($query) => $query->whereKey($serviceId))
                ->with(['attendances' => fn ($query) => $query->where('attendance_date', $operationalDate)])
                ->get();

            if ($handlerTeams->isEmpty()) {
                $teamStatus = 'no_handler_team';
                $emptyReason = 'Belum ada unit kerja pengampu aktif yang ditugaskan untuk menangani layanan ini.';
            } else {
                $hasPresent = $handlerTeams->contains(fn ($t) => $t->attendances->first()?->status === 'present');
                $hasAbsent = $handlerTeams->contains(fn ($t) => $t->attendances->first()?->status === 'absent');

                if ($hasPresent) {
                    $teamStatus = 'no_eligible_staff';
                    $emptyReason = "Unit kerja pengampu hadir pada tanggal operasional ({$operationalDate}), namun tidak ada pegawai aktif yang memenuhi syarat sebagai penanggung jawab layanan ini.";
                } elseif ($hasAbsent) {
                    $teamStatus = 'absent';
                    $emptyReason = "Unit kerja pengampu tercatat tidak hadir pada tanggal operasional ({$operationalDate}). Layanan tidak dapat ditugaskan saat unit kerja tidak hadir.";
                } else {
                    $teamStatus = 'unrecorded';
                    $emptyReason = "Kehadiran unit kerja pengampu belum dicatat pada tanggal operasional ({$operationalDate}). Catat kehadiran terlebih dahulu pada menu Kehadiran Tim Kerja.";
                }
            }
        }

        $ineligibleCandidates = $isLeadership && $service !== null
            ? $this->ineligibleLeadershipDiagnostics($service, collect($candidates)->pluck('id')->all())
            : [];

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
            'ineligible_candidates' => $ineligibleCandidates,
            'operational_date' => $operationalDate,
            'team_status' => $teamStatus,
            'empty_reason' => $emptyReason,
        ];
    }

    /**
     * Collect read-only diagnostic reasons why SEKPRI members or Sekretaris Pimpinan accounts
     * cannot appear as assignable PIC candidates.
     *
     * @param  list<string>  $eligibleStaffIds
     * @return list<array{name: string, email: string|null, reason: string}>
     */
    private function ineligibleLeadershipDiagnostics(Service $service, array $eligibleStaffIds): array
    {
        $diagnostics = [];
        $seenKeys = [];
        $validation = app(AssignmentValidationService::class);

        $sekpriTeam = Team::query()->where('code', 'SEKPRI')->first();
        if ($sekpriTeam !== null) {
            $teamStaff = $sekpriTeam->staff()
                ->withTrashed()
                ->wherePivot('is_active', true)
                ->with('user:id,email')
                ->orderBy('name')
                ->get();

            foreach ($teamStaff as $staff) {
                if (in_array($staff->id, $eligibleStaffIds, true)) {
                    continue;
                }

                try {
                    $validation->eligibleTeam($service, $staff);
                } catch (\InvalidArgumentException $e) {
                    $key = 'staff:'.$staff->id;
                    $seenKeys[$key] = true;
                    $diagnostics[] = [
                        'name' => $staff->name,
                        'email' => $staff->user?->email ?? $staff->email,
                        'reason' => $e->getMessage(),
                    ];
                }
            }
        }

        $secretaryUsers = User::role(RoleName::LEADERSHIP_SECRETARY->value)
            ->with(['staff' => fn ($query) => $query->withTrashed()->with('user:id,email')])
            ->orderBy('name')
            ->get();

        foreach ($secretaryUsers as $user) {
            $staff = $user->staff;
            if ($staff === null) {
                $key = 'user:'.$user->id;
                if (! isset($seenKeys[$key])) {
                    $seenKeys[$key] = true;
                    $diagnostics[] = [
                        'name' => $user->name,
                        'email' => $user->email,
                        'reason' => 'Akun Sekretaris Pimpinan belum tertaut ke profil Pegawai (Staff).',
                    ];
                }

                continue;
            }

            if (in_array($staff->id, $eligibleStaffIds, true)) {
                continue;
            }

            $key = 'staff:'.$staff->id;
            if (isset($seenKeys[$key])) {
                continue;
            }
            $seenKeys[$key] = true;

            try {
                $validation->eligibleTeam($service, $staff);
            } catch (\InvalidArgumentException $e) {
                $diagnostics[] = [
                    'name' => $staff->name,
                    'email' => $user->email,
                    'reason' => $e->getMessage(),
                ];
            }
        }

        return $diagnostics;
    }
}
