<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Exports\StaffAttendanceExport;
use App\Http\Requests\StaffAttendance\IndexStaffAttendanceRequest;
use App\Http\Requests\StaffAttendance\StoreStaffAttendanceRequest;
use App\Http\Requests\StaffAttendance\UpdateStaffAttendanceRequest;
use App\Models\Service;
use App\Models\StaffAttendance;
use App\Services\StaffAttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StaffAttendanceController extends Controller
{
    public function __construct(private readonly StaffAttendanceService $staffAttendanceService) {}

    public function index(IndexStaffAttendanceRequest $request): Response
    {
        $filters = $this->filters($request);

        return Inertia::render('staff-attendances/index', [
            'services' => $this->staffAttendanceService->serviceOverview($filters),
            'staff' => $this->staffAttendanceService->getAttendanceForDate($filters['date']),
            'serviceOptions' => $this->staffAttendanceService->serviceOptions(),
            'filters' => $filters,
            'layout_variant' => $request->user()->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin',
        ]);
    }

    public function show(IndexStaffAttendanceRequest $request, Service $service): Response
    {
        $filters = $this->filters($request);
        $filters['service_id'] = $service->id;
        $services = $this->staffAttendanceService->serviceOverview($filters);
        abort_unless($services->count() === 1, 404);

        return Inertia::render('staff-attendances/show', [
            'service' => $services->items()[0],
            'filters' => $filters,
            'layout_variant' => $request->user()->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin',
        ]);
    }

    public function export(IndexStaffAttendanceRequest $request): BinaryFileResponse
    {
        $filters = $this->filters($request);
        $period = $filters['mode'] === 'range' ? "{$filters['start_date']} – {$filters['end_date']}" : $filters['date'];
        $filename = $filters['mode'] === 'range'
            ? "Kehadiran_Pegawai_{$filters['start_date']}_{$filters['end_date']}.xlsx"
            : "Kehadiran_Pegawai_{$filters['date']}.xlsx";

        return app(Excel::class)->download(
            new StaffAttendanceExport($this->staffAttendanceService->exportRows($filters), $period),
            $filename,
        );
    }

    public function store(StoreStaffAttendanceRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $this->staffAttendanceService->recordAttendance($request->staff(), $validated['attendance_date'], StaffAttendanceStatus::from($validated['status']), $request->user());

        return back()->with('success', 'Kehadiran pegawai berhasil dicatat.');
    }

    public function selfCheckIn(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasRole(RoleName::STAFF->value), 403);

        $staff = $request->user()->staff;
        abort_unless($staff?->is_active && ! $staff->trashed(), 422, 'Profil pegawai aktif tidak ditemukan.');

        $attendance = $this->staffAttendanceService->selfCheckIn($staff, $request->user());

        return back()->with(
            'success',
            $attendance->wasRecentlyCreated
                ? 'Absensi berhasil dicatat.'
                : "Anda sudah melakukan absensi hari ini pada {$attendance->recorded_at->timezone('Asia/Jakarta')->format('H.i')} WIB.",
        );
    }

    public function update(UpdateStaffAttendanceRequest $request, StaffAttendance $attendance): RedirectResponse
    {
        $this->staffAttendanceService->updateAttendanceStatus($attendance, StaffAttendanceStatus::from($request->validated('status')), $request->user());

        return back()->with('success', 'Status kehadiran pegawai berhasil diperbarui.');
    }

    /** @return array{mode: string, date: string, start_date: ?string, end_date: ?string, search: ?string, service_id: ?string, status: ?string} */
    private function filters(IndexStaffAttendanceRequest $request): array
    {
        $validated = $request->validated();
        $date = $validated['date'] ?? now('Asia/Jakarta')->toDateString();

        return [
            'mode' => $validated['mode'] ?? 'daily',
            'date' => $date,
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'search' => $validated['search'] ?? null,
            'service_id' => $validated['service_id'] ?? null,
            'status' => $validated['status'] ?? null,
        ];
    }
}
