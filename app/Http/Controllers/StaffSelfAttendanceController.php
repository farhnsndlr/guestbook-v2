<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Http\Requests\StaffAttendance\IndexSelfAttendanceRequest;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Services\StaffAttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffSelfAttendanceController extends Controller
{
    public function __construct(private readonly StaffAttendanceService $staffAttendanceService) {}

    public function index(IndexSelfAttendanceRequest $request): Response
    {
        $staff = $this->activeStaff($request);
        [$startDate, $endDate] = $this->period($request);
        $query = StaffAttendance::query()
            ->where('staff_id', $staff->id)
            ->whereBetween('attendance_date', [$startDate, $endDate]);
        $present = (clone $query)->where('status', StaffAttendanceStatus::Present)->count();
        $absent = (clone $query)->where('status', StaffAttendanceStatus::Absent)->count();
        $today = StaffAttendance::query()
            ->with(['recordedBy:id,name', 'staff:id,user_id'])
            ->where('staff_id', $staff->id)
            ->whereDate('attendance_date', now('Asia/Jakarta')->toDateString())
            ->first();

        return Inertia::render('staff-self-attendance/index', [
            'today' => $this->attendanceData($today),
            'summary' => [
                'total' => $present + $absent,
                'present' => $present,
                'absent' => $absent,
                'percentage' => $present + $absent > 0 ? round($present / ($present + $absent) * 100, 1) : null,
            ],
            'attendances' => (clone $query)
                ->with(['recordedBy:id,name', 'staff:id,user_id'])
                ->latest('attendance_date')
                ->latest('id')
                ->paginate(10)
                ->withQueryString()
                ->through(fn (StaffAttendance $attendance): array => $this->attendanceData($attendance)),
            'filters' => [
                'period' => $request->validated('period', 'current_month'),
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'layout_variant' => 'staff',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasRole(RoleName::STAFF->value), 403);
        $staff = $this->activeStaff($request);
        $attendance = $this->staffAttendanceService->selfCheckIn($staff, $request->user());

        return back()->with('success', $attendance->wasRecentlyCreated
            ? 'Absensi berhasil dicatat.'
            : ($attendance->status === StaffAttendanceStatus::Absent
                ? 'Anda telah ditandai tidak hadir. Perubahan hanya dapat dilakukan petugas berwenang.'
                : 'Anda sudah melakukan absensi hari ini.'));
    }

    private function activeStaff(Request $request): Staff
    {
        $staff = $request->user()?->staff;
        abort_unless($staff?->is_active && ! $staff->trashed(), 422, 'Profil pegawai aktif tidak ditemukan.');

        return $staff;
    }

    /** @return array{0: string, 1: string} */
    private function period(IndexSelfAttendanceRequest $request): array
    {
        $today = CarbonImmutable::now('Asia/Jakarta');

        return match ($request->validated('period', 'current_month')) {
            'previous_month' => [$today->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'current_year' => [$today->startOfYear()->toDateString(), $today->endOfYear()->toDateString()],
            'custom' => [$request->validated('start_date'), $request->validated('end_date')],
            default => [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()],
        };
    }

    /** @return array<string, mixed>|null */
    private function attendanceData(?StaffAttendance $attendance): ?array
    {
        if (! $attendance) {
            return null;
        }

        return [
            'id' => $attendance->id,
            'attendance_date' => $attendance->attendance_date->toDateString(),
            'status' => $attendance->status->value,
            'recorded_at' => $attendance->recorded_at->toISOString(),
            'recorded_by' => $attendance->recorded_by === $attendance->staff?->user_id ? 'Diri sendiri' : ($attendance->recordedBy?->roles()->value('name') ?? $attendance->recordedBy?->name),
            'notes' => null,
        ];
    }
}
