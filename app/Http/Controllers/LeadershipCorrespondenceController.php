<?php

namespace App\Http\Controllers;

use App\Exports\ArraySheet;
use App\Http\Requests\LeadershipCorrespondence\IndexLeadershipCorrespondenceRequest;
use App\Http\Requests\LeadershipCorrespondence\LeadershipCorrespondenceActionRequest;
use App\Models\Appointment;
use App\Models\LeadershipCorrespondence;
use App\Services\LeadershipCorrespondenceService;
use App\Services\MeetingAssignmentService;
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
            'visit.assignmentLetter:id,assignable_id,assignable_type,file_name,file_size',
            'appointment.visitor',
            'appointment.service',
            'appointment.resultRecorder:id,name',
            'appointment.assignmentLetter:id,assignable_id,assignable_type,file_name,file_size',
            'logs.actor:id,name',
        ]);

        $appointment = $leadershipCorrespondence->appointment;
        $appointmentCapabilities = [
            'can_start' => false,
            'can_complete' => false,
            'can_record_result' => false,
        ];

        if ($appointment !== null) {
            $user = auth()->user();
            $assignmentValid = app(MeetingAssignmentService::class)->hasCompleteAssignment($appointment);

            $appointmentCapabilities = [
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
            ->with(['visit.visitor:id,name', 'visit.service:id,name,workflow_type', 'appointment.visitor:id,name', 'appointment.service:id,name,workflow_type'])
            ->when(($filters['status'] ?? null) && $filters['status'] !== 'all', fn ($query) => $query->where('status', $filters['status']))
            ->when($filters['start_date'] ?? null, fn ($query, $startDate) => $query->whereDate('submitted_at', '>=', $startDate))
            ->when($filters['end_date'] ?? null, fn ($query, $endDate) => $query->whereDate('submitted_at', '<=', $endDate))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(function ($query) use ($search): void {
                $query->whereHas('visit.visitor', fn ($query) => $query->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('appointment.visitor', fn ($query) => $query->where('name', 'like', "%{$search}%"));
            }));
    }
}
