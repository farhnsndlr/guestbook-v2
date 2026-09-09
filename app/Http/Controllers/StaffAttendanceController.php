<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Http\Requests\StaffAttendance\StoreStaffAttendanceRequest;
use App\Http\Requests\StaffAttendance\UpdateStaffAttendanceRequest;
use App\Models\StaffAttendance;
use App\Services\StaffAttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffAttendanceController extends Controller
{
    public function __construct(private readonly StaffAttendanceService $staffAttendanceService) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', StaffAttendance::class);
        $date = $request->date('date')?->toDateString() ?? now()->toDateString();

        return Inertia::render('staff-attendances/index', [
            'date' => $date,
            'staff' => $this->staffAttendanceService->getAttendanceForDate($date),
            'layout_variant' => $request->user()->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin',
        ]);
    }

    public function store(StoreStaffAttendanceRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $this->staffAttendanceService->recordAttendance(
            $request->staff(),
            $validated['attendance_date'],
            StaffAttendanceStatus::from($validated['status']),
            $request->user(),
        );

        return back()->with('success', 'Kehadiran pegawai berhasil dicatat.');
    }

    public function update(UpdateStaffAttendanceRequest $request, StaffAttendance $attendance): RedirectResponse
    {
        $this->staffAttendanceService->updateAttendanceStatus(
            $attendance,
            StaffAttendanceStatus::from($request->validated('status')),
            $request->user(),
        );

        return back()->with('success', 'Status kehadiran pegawai berhasil diperbarui.');
    }
}
