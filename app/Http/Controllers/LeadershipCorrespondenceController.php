<?php

namespace App\Http\Controllers;

use App\Enums\VisitSource;
use App\Exports\ArraySheet;
use App\Http\Requests\LeadershipCorrespondence\IndexLeadershipCorrespondenceRequest;
use App\Http\Requests\LeadershipCorrespondence\LeadershipCorrespondenceActionRequest;
use App\Models\Appointment;
use App\Models\LeadershipCorrespondence;
use App\Services\LeadershipCorrespondenceService;
use App\Services\MeetingAssignmentService;
use App\Services\MeetingMilestoneService;
use App\Services\ServiceAvailabilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LeadershipCorrespondenceController extends Controller
{
    public function __construct(private LeadershipCorrespondenceService $service) {}

    public function index(IndexLeadershipCorrespondenceRequest $request): Response
    {
        $filters = $request->validated();
        $records = $this->query($filters)->latest('submitted_at')->paginate(15)->withQueryString();

        return Inertia::render('leadership-correspondences/index', [
            'correspondences' => $records,
            'filters' => $filters,
            'canExport' => $request->user()->can('export', LeadershipCorrespondence::class),
            'layout_variant' => 'secretary',
        ]);
    }

    public function show(LeadershipCorrespondence $leadershipCorrespondence): Response
    {
        $this->authorize('view', $leadershipCorrespondence);
        $leadershipCorrespondence->load([
            'visit.visitor',
            'visit.service',
            'visit.team',
            'visit.staff',
            'visit.assignedBy:id,name',
            'visit.resultRecorder:id,name',
            'visit.logs.actor:id,name',
            'visit.assignmentLetter:id,assignable_id,assignable_type,file_name,file_size',
            'appointment.visitor',
            'appointment.service',
            'appointment.team',
            'appointment.staff',
            'appointment.assignedBy:id,name',
            'appointment.resultRecorder:id,name',
            'appointment.assignmentLetter:id,assignable_id,assignable_type,file_name,file_size',
            'logs.actor:id,name',
        ]);

        $appointment = $leadershipCorrespondence->appointment;
        $appointmentCapabilities = [
            'can_verify' => false,
            'can_reject' => false,
            'can_reschedule' => false,
            'can_start' => false,
            'can_complete' => false,
            'can_record_result' => false,
        ];

        if ($appointment !== null) {
            $user = auth()->user();
            $assignmentValid = app(MeetingAssignmentService::class)->hasCompleteAssignment($appointment);
            $canReviewAppointment = $user?->can('review', $appointment) ?? false;

            $appointmentCapabilities = [
                'can_verify' => $canReviewAppointment
                    && $appointment->status === 'Pending'
                    && $assignmentValid,
                'can_reject' => $canReviewAppointment
                    && $appointment->status === 'Pending',
                'can_reschedule' => ($user?->can('reschedule', $appointment) ?? false)
                    && $appointment->status === 'Pending',
                'can_start' => ($user?->can('start', $appointment) ?? false)
                    && $appointment->status === 'Approved'
                    && $appointment->started_at === null
                    && $assignmentValid,
                'can_complete' => ($user?->can('complete', $appointment) ?? false)
                    && $appointment->status === 'In Progress'
                    && $assignmentValid,
                'can_record_result' => ($user?->can('recordResult', $appointment) ?? false),
            ];
        }

        $visit = $leadershipCorrespondence->visit;
        $visitCapabilities = [
            'can_verify' => false,
            'can_start_service' => false,
            'can_complete' => false,
            'can_record_result' => false,
        ];
        $visitAssignment = null;
        $visitAvailabilityWarning = null;

        if ($visit !== null) {
            $user = auth()->user();
            $assignmentValid = app(MeetingAssignmentService::class)->hasCompleteAssignment($visit);
            $teamUnavailable = $visit->team_id !== null
                && ($visit->team === null || ! app(ServiceAvailabilityService::class)->isTeamAvailableForVisit($visit->team, $visit));

            if ($teamUnavailable) {
                $visitAvailabilityWarning = 'Tim tidak tersedia pada tanggal kunjungan.';
            }

            $visitCapabilities = [
                'can_verify' => ($user?->can('reception', $visit) ?? false)
                    && $assignmentValid
                    && $visit->visit_status === 'Created',
                'can_start_service' => ($user?->can('service', $visit) ?? false)
                    && $assignmentValid
                    && ! $teamUnavailable
                    && in_array($visit->visit_status, ['Verified', 'Checked-in', 'Waiting'], true)
                    && $visit->started_at === null,
                'can_complete' => ($user?->can('service', $visit) ?? false)
                    && $assignmentValid
                    && $visit->visit_status === 'In Service',
                'can_record_result' => $user?->can('recordResult', $visit) ?? false,
            ];

            $visitAssignment = [
                'team_id' => $visit->team_id,
                'staff_id' => $visit->staff_id,
                'assigned_at' => $visit->assigned_at,
                'team' => $visit->team?->only(['id', 'code', 'name']),
                'staff' => $visit->staff?->only(['id', 'name']),
                'assigned_by' => $visit->assignedBy?->only(['id', 'name']),
            ];
        }

        return Inertia::render('leadership-correspondences/show', [
            'correspondence' => $leadershipCorrespondence,
            'can' => [
                'verify' => auth()->user()?->can('verify', $leadershipCorrespondence) ?? false,
                'approve' => auth()->user()?->can('approve', $leadershipCorrespondence) ?? false,
                'reject' => auth()->user()?->can('reject', $leadershipCorrespondence) ?? false,
                'requestRevision' => auth()->user()?->can('requestRevision', $leadershipCorrespondence) ?? false,
                'forwardToLeadership' => auth()->user()?->can('forwardToLeadership', $leadershipCorrespondence) ?? false,
                'recordResponse' => auth()->user()?->can('recordResponse', $leadershipCorrespondence) ?? false,
                'complete' => auth()->user()?->can('complete', $leadershipCorrespondence) ?? false,
            ],
            'appointment_capabilities' => $appointmentCapabilities,
            'visit_capabilities' => $visitCapabilities,
            'visit_assignment' => $visitAssignment,
            'visit_availability_warning' => $visitAvailabilityWarning,
            'visit_milestones' => $visit !== null ? app(MeetingMilestoneService::class)->forVisit($visit) : [],
            'is_walk_in_visit' => $visit !== null && $visit->visit_source === VisitSource::WALK_IN->value,
            'layout_variant' => 'secretary',
        ]);
    }

    public function downloadLetter(LeadershipCorrespondence $leadershipCorrespondence): BinaryFileResponse|RedirectResponse
    {
        return $this->letterResponse($leadershipCorrespondence, true);
    }

    public function previewLetter(LeadershipCorrespondence $leadershipCorrespondence): BinaryFileResponse|RedirectResponse
    {
        return $this->letterResponse($leadershipCorrespondence, false);
    }

    private function letterResponse(LeadershipCorrespondence $leadershipCorrespondence, bool $download): BinaryFileResponse|RedirectResponse
    {
        $this->authorize('view', $leadershipCorrespondence);

        $letter = $leadershipCorrespondence->subject()->assignmentLetter;
        if ($letter === null) {
            return back()->with('error', 'Surat tugas tidak ditemukan.');
        }

        $disk = Storage::disk('assignment-letters');
        if (! $disk->exists($letter->file_path)) {
            return back()->with('error', 'File surat tugas tidak ditemukan.');
        }

        return response()->file($disk->path($letter->file_path), [
            'Content-Disposition' => sprintf('%s; filename="%s"', $download ? 'attachment' : 'inline', str_replace('"', '', $letter->file_name)),
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function export(IndexLeadershipCorrespondenceRequest $request): BinaryFileResponse
    {
        $this->authorize('export', LeadershipCorrespondence::class);
        $rows = [
            [
                'No. Referensi',
                'Jenis Alur',
                'Pemohon',
                'Status Korespondensi',
                'Status Janji Temu',
                'Jadwal Pertemuan',
                'Realisasi Pertemuan',
                'Hasil Pertemuan',
                'Tindak Lanjut',
                'Tanggal Pengajuan',
                'Tanggal Keputusan',
                'Respons Publik Pimpinan',
                'Respons Internal Pimpinan',
            ],
        ];

        foreach ($this->query($request->validated())->get() as $record) {
            $subject = $record->subject();
            $isAppointment = $subject instanceof Appointment;

            $scheduledAt = $isAppointment ? ($subject->scheduled_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i') ?? '-') : '-';
            $appointmentStatus = $isAppointment ? $subject->status : ($subject->visit_status ?? '-');

            $meetingRealization = '-';
            if ($subject->completed_at) {
                $meetingRealization = 'Selesai ('.$subject->completed_at->timezone('Asia/Jakarta')->format('Y-m-d H:i').')';
            } elseif ($subject->started_at) {
                $meetingRealization = 'Sedang Berlangsung ('.$subject->started_at->timezone('Asia/Jakarta')->format('Y-m-d H:i').')';
            } elseif ($isAppointment && in_array($subject->status, ['Cancelled', 'Rejected'])) {
                $meetingRealization = 'Batal/Ditolak';
            }

            $rows[] = [
                strtoupper(substr($subject->id, 0, 8)),
                $subject->service->workflow_type->value ?? 'Korespondensi Pimpinan',
                $subject->visitor?->name ?? '-',
                $record->status->value,
                $appointmentStatus,
                $scheduledAt,
                $meetingRealization,
                $subject->meeting_result ?? '-',
                $subject->follow_up ?? '-',
                $record->submitted_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i') ?? '-',
                $record->decided_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i') ?? '-',
                $record->public_response ?? '-',
                $record->internal_response ?? '-',
            ];
        }

        return Excel::download(new ArraySheet('Korespondensi', $rows), 'Leadership_Correspondence.xlsx');
    }

    public function verify(LeadershipCorrespondenceActionRequest $request, string $subject, LeadershipCorrespondence $leadershipCorrespondence): RedirectResponse
    {
        $this->service->verify($leadershipCorrespondence, $request->user(), $request->validated('director_email'));

        return back()->with('success', 'Status korespondensi pimpinan diperbarui.');
    }

    public function approve(LeadershipCorrespondenceActionRequest $request, string $subject, LeadershipCorrespondence $leadershipCorrespondence): RedirectResponse
    {
        $this->service->approve($leadershipCorrespondence, $request->user(), $request->validated('director_email'));

        return back()->with('success', 'Status korespondensi pimpinan diperbarui.');
    }

    public function reject(LeadershipCorrespondenceActionRequest $request, string $subject, LeadershipCorrespondence $leadershipCorrespondence): RedirectResponse
    {
        $this->service->reject($leadershipCorrespondence, $request->user(), $request->validated('reason'));

        return back()->with('success', 'Status korespondensi pimpinan diperbarui.');
    }

    public function requestRevision(LeadershipCorrespondenceActionRequest $request, string $subject, LeadershipCorrespondence $leadershipCorrespondence): RedirectResponse
    {
        $this->service->requestRevision($leadershipCorrespondence, $request->user(), $request->validated('reason'), $request->validated('public_notes'));

        return back()->with('success', 'Status korespondensi pimpinan diperbarui.');
    }

    public function forwardToLeadership(LeadershipCorrespondenceActionRequest $request, string $subject, LeadershipCorrespondence $leadershipCorrespondence): RedirectResponse
    {
        $this->service->forwardToLeadership($leadershipCorrespondence, $request->user(), $request->validated('director_email'));

        return back()->with('success', 'Status korespondensi pimpinan diperbarui.');
    }

    public function recordResponse(LeadershipCorrespondenceActionRequest $request, string $subject, LeadershipCorrespondence $leadershipCorrespondence): RedirectResponse
    {
        $this->service->recordResponse(
            $leadershipCorrespondence,
            $request->user(),
            $request->validated('public_response'),
            $request->validated('internal_response'),
        );

        return back()->with('success', 'Status korespondensi pimpinan diperbarui.');
    }

    public function complete(LeadershipCorrespondenceActionRequest $request, string $subject, LeadershipCorrespondence $leadershipCorrespondence): RedirectResponse
    {
        $this->service->complete($leadershipCorrespondence, $request->user());

        return back()->with('success', 'Status korespondensi pimpinan diperbarui.');
    }

    public function updateDirectorEmail(LeadershipCorrespondenceActionRequest $request, ?string $subject = null, ?LeadershipCorrespondence $leadershipCorrespondence = null): RedirectResponse
    {
        $correspondence = $leadershipCorrespondence ?? $request->route('leadershipCorrespondence');
        $this->service->updateDirectorEmail($correspondence, $request->user(), $request->validated('director_email'));

        return back()->with('success', 'Email Direktur tujuan berhasil diperbarui.');
    }

    /** @param array<string, mixed> $filters */
    private function query(array $filters)
    {
        return LeadershipCorrespondence::query()
            ->with([
                'visit.visitor:id,name',
                'visit.service:id,name,workflow_type',
                'visit.staff:id,name',
                'appointment.visitor:id,name',
                'appointment.service:id,name,workflow_type',
                'appointment.staff:id,name',
                'appointment.team:id,code,name',
            ])
            ->when(($filters['status'] ?? null) && $filters['status'] !== 'all', fn ($query) => $query->where('status', $filters['status']))
            ->when($filters['start_date'] ?? null, fn ($query, $startDate) => $query->whereDate('submitted_at', '>=', $startDate))
            ->when($filters['end_date'] ?? null, fn ($query, $endDate) => $query->whereDate('submitted_at', '<=', $endDate))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(function ($query) use ($search): void {
                $query->whereHas('visit.visitor', fn ($query) => $query->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('appointment.visitor', fn ($query) => $query->where('name', 'like', "%{$search}%"));
            }));
    }
}
