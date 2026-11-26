<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Requests\ServiceResultRequest;
use App\Http\Requests\Visit\IndexVisitRequest;
use App\Http\Requests\Visit\StoreVisitRequest;
use App\Http\Requests\Visit\UpdateVisitRequest;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Visit;
use App\Models\VisitLog;
use App\Models\Visitor;
use App\Services\AssignmentLetterService;
use App\Services\AssignmentValidationService;
use App\Services\MeetingAssignmentService;
use App\Services\MeetingMilestoneService;
use App\Services\NotificationService;
use App\Services\QrCodeService;
use App\Services\ServiceAvailabilityService;
use App\Services\ServiceBreakService;
use App\Services\StaffAttendanceService;
use App\Services\VisitManagementService;
use App\Services\VisitWorkflowService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class VisitController extends Controller
{
    public function __construct(
        protected VisitManagementService $visitService,
        protected AssignmentLetterService $letterService,
        protected VisitWorkflowService $workflowService,
        protected NotificationService $notificationService,
        protected QrCodeService $qrCodeService,
        protected ServiceAvailabilityService $availability,
        protected MeetingMilestoneService $meetingMilestoneService,
        protected ?StaffAttendanceService $staffAttendanceService = null,
    ) {
        $this->staffAttendanceService ??= app(StaffAttendanceService::class);
    }

    public function index(IndexVisitRequest $request): Response
    {
        $this->authorize('viewAny', Visit::class);

        $filters = $request->safe()->only(['date', 'start_date', 'end_date', 'search', 'visit_status', 'visit_source', 'service_id', 'staff_id', 'assignment', 'sort_by', 'sort_direction']);
        if (empty($filters['start_date']) && empty($filters['end_date'])) {
            $filters['date'] = $filters['date'] ?? Carbon::today('Asia/Jakarta')->toDateString();
        } else {
            unset($filters['date']);
        }

        // Staff see only visits assigned to their own Staff profile.
        // A Staff user without a linked profile matches nothing → empty list.
        $user = $request->user();
        $isStaffPortal = $user && $user->hasRole(RoleName::STAFF->value)
            && ! $user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);
        if ($isStaffPortal) {
            $filters['staff_id'] = $user->staff?->id ?? 'none';
        }

        $visits = $this->visitService->list($filters, 10);

        return Inertia::render('visits/index', [
            'visits' => $visits,
            'staff' => $isStaffPortal
                ? []
                : Staff::active()->orderBy('name')->get(['id', 'name']),
            'services' => Service::active()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'date' => $filters['date'] ?? '',
                'start_date' => $filters['start_date'] ?? '',
                'end_date' => $filters['end_date'] ?? '',
                'search' => $filters['search'] ?? '',
                'visit_status' => $filters['visit_status'] ?? '',
                'visit_source' => $filters['visit_source'] ?? '',
                'service_id' => $filters['service_id'] ?? '',
                'staff_id' => $filters['staff_id'] ?? '',
                'assignment' => $filters['assignment'] ?? 'all',
                'sort_by' => $filters['sort_by'] ?? 'created_at',
                'sort_direction' => $filters['sort_direction'] ?? 'desc',
            ],
            'can' => [
                // Administrative update/delete controls stay out of the staff portal.
                // Staff receive per-visit reception/service capabilities on show.
                'create' => $request->user()?->can('create', Visit::class) ?? false,
                'update' => ! $isStaffPortal && ($request->user()?->hasPermissionTo(PermissionName::VISITOR_SERVICE_MANAGE->value) ?? false),
                'delete' => $request->user()?->hasAnyRole(['Administrator']) ?? false,
                // reception is deliberately absent from the index: the reception
                // capability is per-visit and only meaningful on the detail page
                // (visits/show gates the workflow strip on can('reception')).
            ],
            'layout_variant' => $isStaffPortal ? 'staff' : ($user?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin'),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Visit::class);

        $validated = $request->validate([
            'visit_date' => ['nullable', 'date_format:Y-m-d'],
            'service_id' => ['nullable', 'uuid', 'exists:services,id'],
            'service' => ['nullable', 'string', 'exists:services,code'],
        ]);
        $visitDate = ! empty($validated['visit_date']) ? $validated['visit_date'] : Carbon::today('Asia/Jakarta')->toDateString();
        $serviceId = ! empty($validated['service_id'])
            ? $validated['service_id']
            : (! empty($validated['service']) ? Service::where('code', $validated['service'])->value('id') : null);

        $service = $serviceId ? Service::findOrFail($serviceId) : null;
        $validation = app(AssignmentValidationService::class);
        $availableStaff = $service ? $validation->candidates($service, $visitDate) : new Collection;
        $defaultStaff = $service ? $validation->defaultCandidate($service, $availableStaff) : null;

        return Inertia::render('visits/create', [
            'visitors' => Visitor::active()->orderBy('name')->get(['id', 'name', 'phone']),
            'teams' => $this->availability->getAvailableTeams($visitDate, $serviceId)->map->only(['id', 'code', 'name']),
            'staff' => $availableStaff->map->only(['id', 'name']),
            'defaultStaffId' => $defaultStaff?->id,
            'services' => $this->availability->getAvailableServices($visitDate)->map->only(['id', 'code', 'name']),
            'visitDate' => $visitDate,
            'serviceId' => $serviceId,
            'layout_variant' => $request->user()?->hasRole(RoleName::STAFF->value) ? 'staff' : ($request->user()?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin'),
            'isBreakTime' => app(ServiceBreakService::class)->isBreakTime(),
            'breakMessage' => app(ServiceBreakService::class)->getBreakMessage(),
        ]);
    }

    public function store(StoreVisitRequest $request): RedirectResponse
    {
        try {
            // Single transaction: the visit record and its required assignment
            // letter commit (or roll back) together. A storage failure never
            // leaves an orphan visit without its letter.
            DB::transaction(function () use ($request, &$visit) {
                $visit = $this->visitService->create($request->validated());
                $this->letterService->upload($visit, $request->file('letter'));
            });

            if ($visit->visit_source === 'Walk-in') {
                $this->notificationService->notifyNewWalkInVisit($visit);
            } else {
                $this->notifyAssignedStaff($visit);
            }
        } catch (\InvalidArgumentException|\OverflowException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('visits.index')->with('success', 'Kunjungan langsung berhasil dibuat.');
    }

    /**
     * Notify the assigned staff that a new visit targets them.
     */
    private function notifyAssignedStaff(Visit $visit): void
    {
        $staff = $visit->staff;
        if (! $staff) {
            return;
        }

        $dateFormatted = $visit->created_at->translatedFormat('l, d F Y, H:i').' WIB';
        $visitor = $visit->visitor;

        $details = [
            'Pengunjung' => $visitor?->name ?? 'Pengunjung',
            'Instansi' => $visitor?->institution_name ?: 'Umum / Mandiri',
            'Layanan' => $visit->service?->name ?? '-',
            'Waktu Kedatangan' => $dateFormatted,
        ];

        $this->notificationService->notifyStaff(
            $staff,
            NotificationService::TYPE_VISIT_CREATED,
            'Kunjungan Baru',
            "{$visitor?->name} telah hadir di kantor untuk keperluan layanan {$visit->service?->name}. Silakan periksa detail kunjungan melalui portal.",
            route('visits.show', $visit),
            'Lihat Detail Kunjungan',
            $details,
        );
    }

    public function show(Request $request, Visit $visit): Response
    {
        $user = $request->user();
        $isVisitorPortal = $user?->hasRole(RoleName::REGISTERED_VISITOR->value) ?? false;

        $baseRelations = [
            'visitor.user:id,name,email',
            'service',
            'assignmentLetter',
            'leadershipCorrespondence',
            'team',
        ];

        if ($isVisitorPortal) {
            $visit->loadMissing([
                ...$baseRelations,
                'staff',
            ]);
        } else {
            $visit->loadMissing([
                ...$baseRelations,
                'appointment',
                'staff',
                'assignedBy:id,name',
                'resultRecorder:id,name',
                'logs.actor',
                'feedback',
            ]);
        }

        $this->authorize('view', $visit);

        $correspondence = $visit->leadershipCorrespondence;
        $canViewCorrespondence = $correspondence !== null && ($user?->can('view', $correspondence) ?? false);

        if (! $isVisitorPortal && $canViewCorrespondence) {
            $visit->loadMissing(['leadershipCorrespondence.logs.actor']);
        } else {
            $visit->unsetRelation('leadershipCorrespondence');
        }

        $feedbackSubmitted = $visit->feedback()->exists();
        $isSecretaryPortal = $user && $user->hasRole(RoleName::LEADERSHIP_SECRETARY->value)
            && ! $user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);
        $isStaffPortal = $user && $user->hasRole(RoleName::STAFF->value)
            && ! $user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);
        $canViewVisitor = ! $isVisitorPortal
            && $visit->visitor !== null
            && ($user?->can('view', $visit->visitor) ?? false);
        $visitorDetailUrl = $canViewVisitor
            ? ($isStaffPortal
                ? route('staff-visitors.show', ['visitor' => $visit->visitor, 'return_to' => $request->getRequestUri()])
                : route('visitors.show', ['visitor' => $visit->visitor, 'return_to' => $request->getRequestUri()]))
            : null;

        $feedbackQr = null;
        if ($visit->visit_status === 'Completed' && $visit->visit_source === 'Walk-in' && ! $feedbackSubmitted && ! $isVisitorPortal) {
            $token = $visit->ensureFeedbackToken();
            $feedbackUrl = route('public.feedback.show', $token);
            $feedbackQr = [
                'url' => $feedbackUrl,
                'svg' => $this->qrCodeService->generateSvg($feedbackUrl, 280, 1),
            ];
        }

        $assignmentIsValid = ! $isVisitorPortal && app(MeetingAssignmentService::class)->hasCompleteAssignment($visit);

        $teamUnavailable = ! $isVisitorPortal && $visit->team_id !== null
            && ($visit->team === null || ! $this->availability->isTeamAvailableForVisit($visit->team, $visit));

        return Inertia::render('visits/show', [
            ...($isVisitorPortal ? [] : ['availability_warning' => $teamUnavailable ? 'Tim tidak tersedia pada tanggal kunjungan.' : null]),
            'visit' => $isVisitorPortal ? [
                ...$visit->only(['id', 'visit_status', 'visit_source', 'queue_number', 'queue_date', 'arrived_at', 'started_at', 'completed_at', 'notes', 'meeting_result', 'follow_up', 'follow_up_status', 'result_recorded_at', 'created_at', 'updated_at']),
                'visitor' => $visit->visitor?->only(['id', 'name', 'phone', 'institution_name', 'address', 'contact_email']),
                'service' => $visit->service?->only(['id', 'code', 'name']),
                'assignment_letter' => $visit->assignmentLetter?->only(['id', 'file_name', 'file_size', 'created_at']),
                'leadership_correspondence' => $visit->leadershipCorrespondence?->only([
                    'status', 'public_notes', 'public_response', 'submitted_at', 'decided_at',
                ]),
            ] : $visit,
            'milestones' => $isVisitorPortal ? [] : $this->meetingMilestoneService->forVisit($visit),
            'feedbackQr' => $feedbackQr,
            'feedbackSubmitted' => $feedbackSubmitted,
            'transitions' => [
                'can_verify' => $assignmentIsValid && $visit->visit_status === 'Created' && ($user?->can('reception', $visit) ?? false),
                'can_start_service' => $assignmentIsValid && ! $teamUnavailable && in_array($visit->visit_status, ['Verified', 'Checked-in', 'Waiting'], true)
                    && $visit->started_at === null && ($user?->can('service', $visit) ?? false),
                'can_complete' => $assignmentIsValid && $visit->visit_status === 'In Service' && ($user?->can('service', $visit) ?? false),
            ],
            'can' => [
                'update' => $request->user()?->can('update', $visit) ?? false,
                'uploadLetter' => $request->user()?->can('uploadLetter', $visit) ?? false,
                'manageLetter' => $request->user()?->can('update', $visit) ?? false,
                'reception' => $request->user()?->can('reception', $visit) ?? false,
                'service' => $request->user()?->can('service', $visit) ?? false,
                'delete' => $request->user()?->can('delete', $visit) ?? false,
                'recordResult' => $request->user()?->can('recordResult', $visit) ?? false,
                'viewVisitor' => $canViewVisitor,
                'assign' => ! $isVisitorPortal && ($request->user()?->can('assign', $visit) ?? false)
                    && app(MeetingAssignmentService::class)->canAssign($visit),
                'viewAssignmentHistory' => $user?->can('viewAssignmentHistory', $visit) ?? false,
            ],
            'assignment' => $isVisitorPortal ? null : [
                'team_id' => $visit->team_id,
                'staff_id' => $visit->staff_id,
                'assigned_at' => $visit->assigned_at,
                'team' => $visit->team?->only(['id', 'code', 'name']),
                'staff' => $visit->staff?->only(['id', 'name']),
                'assigned_by' => $visit->assignedBy?->only(['id', 'name']),
            ],
            'visitorDetailUrl' => $visitorDetailUrl,
            'layout_variant' => $isVisitorPortal ? 'visitor' : ($isSecretaryPortal ? 'secretary' : ($isStaffPortal ? 'staff' : ($user?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin'))),
        ]);
    }

    public function edit(Request $request, Visit $visit): Response
    {
        $this->authorize('update', $visit);

        $validated = $request->validate(['service_id' => ['sometimes', 'required', 'uuid', 'exists:services,id']]);
        $service = Service::findOrFail($validated['service_id'] ?? $visit->service_id);
        $validation = app(AssignmentValidationService::class);
        $staffCandidates = $validation->candidates($service, $this->availability->visitOperationalDate($visit));

        return Inertia::render('visits/edit', [
            'visit' => $visit,
            'staff' => $staffCandidates->map->only(['id', 'name']),
            'defaultStaffId' => $validation->defaultCandidate($service, $staffCandidates)?->id,
            'services' => Service::active()->orderBy('name')->get(['id', 'code', 'name']),
            'layout_variant' => $request->user()?->hasRole(RoleName::STAFF->value) ? 'staff' : ($request->user()?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin'),
        ]);
    }

    public function update(UpdateVisitRequest $request, Visit $visit): RedirectResponse
    {
        try {
            $this->visitService->update($visit, $request->validated(), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('visits.index')->with('success', 'Kunjungan langsung berhasil diperbarui.');
    }

    public function destroy(Request $request, Visit $visit): RedirectResponse
    {
        $this->authorize('delete', $visit);

        $this->visitService->delete($visit);

        return redirect()->route('visits.index')->with('success', 'Kunjungan langsung berhasil dihapus.');
    }

    public function uploadLetter(Request $request, Visit $visit): RedirectResponse
    {
        $this->authorize('uploadLetter', $visit);

        $request->validate(['letter' => ['required', 'file', 'mimes:pdf', 'max:10240']]);

        try {
            $letter = $this->letterService->upload($visit, $request->file('letter'));

            $fileSizeKb = round($letter->file_size / 1024, 1);
            VisitLog::create([
                'visit_id' => $visit->id,
                'previous_status' => $visit->visit_status,
                'new_status' => $visit->visit_status,
                'remarks' => "Surat tugas diunggah: {$letter->file_name} ({$fileSizeKb} KB)",
                'actor_type' => $request->user() ? get_class($request->user()) : null,
                'actor_id' => $request->user()?->id,
            ]);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Surat tugas berhasil diunggah.');
    }

    public function deleteLetter(Request $request, Visit $visit): RedirectResponse
    {
        $this->authorize('update', $visit);

        $letter = $visit->assignmentLetter;
        if (! $letter) {
            return redirect()->back()->with('error', 'Tidak ada surat tugas.');
        }

        $this->letterService->delete($letter);

        return redirect()->back()->with('success', 'Surat tugas berhasil dihapus.');
    }

    public function downloadLetter(Request $request, Visit $visit): BinaryFileResponse|RedirectResponse
    {
        return $this->letterResponse($visit, true);
    }

    public function previewLetter(Request $request, Visit $visit): BinaryFileResponse|RedirectResponse
    {
        return $this->letterResponse($visit, false);
    }

    private function letterResponse(Visit $visit, bool $download): BinaryFileResponse|RedirectResponse
    {
        $this->authorize('view', $visit);

        $letter = $visit->assignmentLetter;
        if (! $letter) {
            return redirect()->back()->with('error', 'Surat tugas tidak ditemukan.');
        }

        $disk = Storage::disk('assignment-letters');
        if (! $disk->exists($letter->file_path)) {
            return redirect()->back()->with('error', 'File surat tugas tidak ditemukan.');
        }

        return response()->file($disk->path($letter->file_path), [
            'Content-Disposition' => sprintf('%s; filename="%s"', $download ? 'attachment' : 'inline', str_replace('"', '', $letter->file_name)),
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function verify(Request $request, Visit $visit): RedirectResponse
    {
        $this->authorize('reception', $visit);
        try {
            $this->workflowService->verify($visit, $request->input('remarks'), actor: $request->user());
            $this->notificationService->markRelatedRead($request->user(), route('visits.show', $visit));
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Kunjungan langsung diverifikasi.');
    }

    public function startService(Request $request, Visit $visit): RedirectResponse
    {
        $this->authorize('service', $visit);
        try {
            $this->workflowService->startService($visit, $request->input('remarks'), actor: $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Pelayanan dimulai.');
    }

    public function recordResult(ServiceResultRequest $request, Visit $visit): RedirectResponse
    {
        $visit->update([
            ...$request->validated(),
            'result_recorded_at' => now(),
            'result_recorded_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Hasil pelayanan berhasil dicatat.');
    }

    public function complete(Request $request, Visit $visit): RedirectResponse
    {
        $this->authorize('service', $visit);
        try {
            $this->workflowService->complete($visit, $request->input('remarks'), actor: $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Kunjungan selesai.');
    }
}
