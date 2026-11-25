<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Exports\TeamAttendanceExport;
use App\Http\Requests\TeamAttendance\IndexTeamAttendanceRequest;
use App\Http\Requests\TeamAttendance\StoreTeamAttendanceRequest;
use App\Http\Requests\TeamAttendance\UpdateTeamAttendanceRequest;
use App\Models\Service;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Services\LeadershipServiceAvailabilityService;
use App\Services\TeamAttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TeamAttendanceController extends Controller
{
    public function __construct(private readonly TeamAttendanceService $attendanceService) {}

    public function index(IndexTeamAttendanceRequest $request): Response
    {
        $filters = $this->filters($request);
        $rows = $this->attendanceService->rows($filters);
        $page = (int) $request->validated('page', 1);

        $availabilityService = app(LeadershipServiceAvailabilityService::class);
        $serviceAvailability = $availabilityService->getForDate($filters['date']);

        return Inertia::render('team-attendances/index', [
            'teams' => (new LengthAwarePaginator($rows->forPage($page, 15)->values(), $rows->count(), 15, $page, ['path' => $request->url()]))->withQueryString(),
            'summary' => $this->attendanceService->summary($rows),
            'filters' => $filters,
            'teamOptions' => Team::query()->active()->orderBy('name')->get(['id', 'code', 'name']),
            'serviceOptions' => Service::query()->active()->orderBy('name')->get(['id', 'name']),
            'canManage' => $request->user()->can('recordDate', [TeamAttendance::class, $filters['date']]),
            'canExport' => $request->user()->can('export', TeamAttendance::class),
            'supportsBulk' => true,
            'supportsNotes' => true,
            'layout_variant' => $request->user()->hasRole(RoleName::ADMINISTRATOR->value)
                ? 'admin'
                : ($request->user()->hasRole(RoleName::LEADERSHIP_SECRETARY->value) ? 'secretary' : 'front_office'),
            'leadership_service' => [
                'active' => $serviceAvailability?->status === 'active',
                'is_active' => $serviceAvailability?->status === 'active',
                'status' => $serviceAvailability?->status ?? 'inactive',
                'opened_at' => $serviceAvailability?->opened_at?->timezone('Asia/Jakarta')->format('d M Y H:i'),
                'activated_at' => $serviceAvailability?->opened_at?->timezone('Asia/Jakarta')->format('d M Y H:i'),
                'opened_by' => $serviceAvailability?->opener?->name,
                'activated_by' => $serviceAvailability?->opener?->name,
                'can_manage' => $request->user()->can(PermissionName::LeadershipCorrespondenceManage->value)
                    || $request->user()->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value, RoleName::LEADERSHIP_SECRETARY->value]),
            ],
            'leadershipServiceAvailability' => [
                'active' => $serviceAvailability?->status === 'active',
                'is_active' => $serviceAvailability?->status === 'active',
                'status' => $serviceAvailability?->status ?? 'inactive',
                'opened_at' => $serviceAvailability?->opened_at?->timezone('Asia/Jakarta')->format('d M Y H:i'),
                'activated_at' => $serviceAvailability?->opened_at?->timezone('Asia/Jakarta')->format('d M Y H:i'),
                'opened_by' => $serviceAvailability?->opener?->name,
                'activated_by' => $serviceAvailability?->opener?->name,
                'can_manage' => $request->user()->can(PermissionName::LeadershipCorrespondenceManage->value)
                    || $request->user()->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value, RoleName::LEADERSHIP_SECRETARY->value]),
            ],
        ]);
    }

    public function store(StoreTeamAttendanceRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $notes = $data['notes'] ?? null;

        if (! empty($data['team_ids'])) {
            $this->attendanceService->recordBulkAttendance($data['team_ids'], $data['attendance_date'], $data['status'], $request->user(), $notes);
        } else {
            $this->attendanceService->recordAttendance(Team::findOrFail($data['team_id']), $data['attendance_date'], $data['status'], $request->user(), $notes);
        }

        return back()->with('success', 'Kehadiran unit kerja berhasil dicatat.');
    }

    public function update(UpdateTeamAttendanceRequest $request, TeamAttendance $attendance): RedirectResponse
    {
        $data = $request->validated();
        $this->attendanceService->updateAttendanceStatus($attendance, $data['status'], $request->user(), array_key_exists('notes', $data) ? $data['notes'] : $attendance->notes);

        return back()->with('success', 'Kehadiran unit kerja berhasil diperbarui.');
    }

    public function export(IndexTeamAttendanceRequest $request): BinaryFileResponse
    {
        $filters = $this->filters($request);

        return app(Excel::class)->download(new TeamAttendanceExport($this->attendanceService->rows($filters), $filters['date']), "Kehadiran_Unit_{$filters['date']}.xlsx");
    }

    private function filters(IndexTeamAttendanceRequest $request): array
    {
        return array_merge(['date' => now('Asia/Jakarta')->toDateString(), 'search' => null, 'team_id' => null, 'service_id' => null, 'status' => null], $request->safe()->except('page'));
    }
}
