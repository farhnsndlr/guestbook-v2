<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Requests\Appointment\DisposeAppointmentRequest;
use App\Http\Requests\Appointment\IndexAppointmentRequest;
use App\Http\Requests\Appointment\StoreAppointmentRequest;
use App\Http\Requests\Appointment\UpdateAppointmentRequest;
use App\Http\Requests\ServiceResultRequest;
use App\Models\Appointment;
use App\Models\AppointmentLog;
use App\Models\Service;
use App\Models\ServiceHour;
use App\Models\Staff;
use App\Models\Visitor;
use App\Rules\AppointmentScheduleDay;
use App\Rules\NotDuringBreakTime;
use App\Services\AppointmentAvailabilityService;
use App\Services\AppointmentService;
use App\Services\AppointmentWorkflowService;
use App\Services\AssignmentLetterService;
use App\Services\AssignmentValidationService;
use App\Services\LeadershipCorrespondenceService;
use App\Services\MeetingAssignmentService;
use App\Services\MeetingMilestoneService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AppointmentController extends Controller
{
    public function __construct(
        protected AppointmentService $appointmentService,
        protected AppointmentWorkflowService $workflowService,
        protected AssignmentLetterService $letterService,
        protected NotificationService $notificationService,
        protected MeetingMilestoneService $meetingMilestoneService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(IndexAppointmentRequest $request): Response|RedirectResponse
    {
        $this->authorize('viewAny', Appointment::class);

        $user = $request->user();
        $isStaffPortal = $user && $user->hasRole(RoleName::STAFF->value)
            && ! $user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);
        $filters = $request->safe()->only(['date', 'start_date', 'end_date', 'search', 'status', 'service_id', 'staff_id', 'assignment', 'sort_by', 'sort_direction']);

        if ($user && $user->hasRole(RoleName::REGISTERED_VISITOR->value)) {
            abort_unless($user->visitor !== null, 403);

            return redirect()->route('history.index', ['type' => 'appointment']);
        }

        if (empty($filters['start_date']) && empty($filters['end_date'])) {
            $filters['date'] = $filters['date'] ?? Carbon::today('Asia/Jakarta')->toDateString();
        } else {
            unset($filters['date']);
        }

        // Staff see only appointments assigned to their own Staff profile.
        // A Staff user without a linked profile matches nothing → empty list.
        if ($isStaffPortal) {
            $filters['staff_id'] = $user->staff?->id ?? 'none';
        }

        $appointments = $this->appointmentService->list($filters, 10);

        return Inertia::render('appointments/index', [
            'appointments' => $appointments,
            'staff' => $isStaffPortal
                ? []
                : Staff::active()->orderBy('name')->get(['id', 'name']),
            'services' => Service::active()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'date' => $filters['date'] ?? '',
                'start_date' => $filters['start_date'] ?? '',
                'end_date' => $filters['end_date'] ?? '',
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? '',
                'service_id' => $filters['service_id'] ?? '',
                'staff_id' => $filters['staff_id'] ?? '',
                'assignment' => $filters['assignment'] ?? 'all',
                'sort_by' => $filters['sort_by'] ?? 'scheduled_at',
                'sort_direction' => $filters['sort_direction'] ?? 'asc',
            ],
            'can' => [
                'create' => $request->user()?->can('create', Appointment::class) ?? false,
                // Administrative update/delete controls stay out of the staff portal.
                // Staff receive their per-appointment workflow capabilities on show.
                'update' => ! $isStaffPortal && ($request->user()?->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value) ?? false),
                'delete' => ! $isStaffPortal && ($request->user()?->hasPermissionTo(PermissionName::APPOINTMENTS_REVIEW->value) ?? false),
            ],
            'layout_variant' => $isStaffPortal ? 'staff' : ($user?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin'),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): Response
    {
        $this->authorize('create', Appointment::class);

        $validated = $request->validate([
            'service_id' => ['nullable', 'uuid', 'exists:services,id'],
            'service' => ['nullable', 'string', 'exists:services,code'],
        ]);
        $serviceId = $validated['service_id'] ?? null;
        if (! $serviceId && $request->has('service')) {
            $serviceId = Service::where('code', $request->query('service'))->value('id');
        }

        $services = Service::active()->orderBy('name')->get(['id', 'code', 'name']);
        $selectedService = $serviceId ? Service::find($serviceId) : null;
        $validation = app(AssignmentValidationService::class);
        $staffCandidates = $selectedService
            ? $validation->candidates($selectedService)
            : new Collection;

        return Inertia::render('appointments/create', [
            'visitors' => Visitor::active()->orderBy('name')->get(['id', 'name', 'phone']),
            'staff' => $staffCandidates->map->only(['id', 'name', 'email']),
            'defaultStaffId' => $selectedService ? $validation->defaultCandidate($selectedService, $staffCandidates)?->id : null,
            'services' => $services,
            'selectedServiceId' => $selectedService?->id,
            'layout_variant' => $request->user()?->hasRole(RoleName::STAFF->value) ? 'staff' : ($request->user()?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin'),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreAppointmentRequest $request): RedirectResponse
    {
        // Registered Visitors must have a complete profile; StoreAppointmentRequest
        // validates this via withValidator() before reaching here.
        try {
            // Single transaction: the appointment record and its required
            // assignment letter commit (or roll back) together. A storage
            // failure never leaves an orphan appointment without its letter.
            DB::transaction(function () use ($request, &$appointment) {
                $appointment = $this->appointmentService->create($request->validated(), $request->user());
                $this->letterService->upload($appointment, $request->file('letter'));
            });

            if (! $appointment->isLeadershipCorrespondenceService()) {
                $this->notifyAssignedStaff($appointment);
            }
            $this->notificationService->notifyNewAppointment($appointment);
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('appointments.index')
            ->with('success', 'Janji temu berhasil dibuat.');
    }

    /**
     * Notify the assigned staff that a new appointment targets them.
     */
    private function notifyAssignedStaff(Appointment $appointment): void
    {
        $staff = $appointment->staff;
        if (! $staff) {
            return;
        }

        $dateFormatted = $appointment->scheduled_at->translatedFormat('l, d F Y');
        $timeFormatted = $appointment->scheduled_at->format('H:i').' WIB';
        $visitor = $appointment->visitor;

        $details = [
            'Pengunjung' => $visitor?->name ?? 'Pengunjung',
            'Instansi' => $visitor?->institution_name ?: 'Umum / Mandiri',
            'Layanan' => $appointment->service?->name ?? '-',
            'Jadwal Pertemuan' => "{$dateFormatted}, {$timeFormatted}",
        ];

        $staff->loadMissing('user');
        $staffUser = $staff->user;
        $appointment->loadMissing('leadershipCorrespondence');
        $isSecretaryRecipient = $staffUser !== null
            && $staffUser->hasRole(RoleName::LEADERSHIP_SECRETARY->value)
            && ! $staffUser->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);
        $url = ($isSecretaryRecipient && $appointment->leadershipCorrespondence !== null && $staffUser->can('view', $appointment->leadershipCorrespondence))
            ? route('leadership-correspondences.show', $appointment->leadershipCorrespondence)
            : route('appointments.show', $appointment);

        $this->notificationService->notifyStaff(
            $staff,
            NotificationService::TYPE_APPOINTMENT_CREATED,
            'Janji Temu Baru',
            "{$visitor?->name} telah mengajukan janji temu baru untuk layanan {$appointment->service?->name}. Silakan periksa detail dan konfirmasi jadwal melalui portal.",
            $url,
            'Tinjau Janji Temu',
            $details,
        );
    }

    public function createVisitor(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if (! $user->hasRole(RoleName::REGISTERED_VISITOR->value)) {
            if ($user->hasRole(RoleName::LEADERSHIP_SECRETARY->value)) {
                return redirect()->route('secretary.dashboard');
            }

            return redirect()->route('dashboard');
        }

        // Unlinked registered visitor fails with 403 (policy requirement)
        abort_unless($user->visitor !== null, 403);

        $visitor = $user->visitor;

        // Incomplete profile blocks appointment booking; redirect to profile
        if (! $visitor->isProfileComplete()) {
            return redirect()
                ->route('profile.edit')
                ->with('error', 'Lengkapi data diri Anda terlebih dahulu sebelum membuat janji temu.');
        }

        $appointmentAvailability = app(AppointmentAvailabilityService::class);
        $services = $appointmentAvailability->getAvailableServices()
            ->map(fn (Service $service) => ['id' => $service->id, 'code' => $service->code, 'name' => $service->name])
            ->values();

        $nowWib = now('Asia/Jakarta');

        return Inertia::render('appointments/visitor/create', [
            'visitor' => $visitor,
            'services' => $services,
            'isBreak' => false,
            'breakMessage' => '',
            'isClosed' => false,
            'closedReason' => null,
            'closedMessage' => null,
            'isUnavailable' => false,
            'unavailableTitle' => null,
            'unavailableDescription' => null,
            'scheduleSummary' => ServiceHour::getActiveScheduleSummary(),
            'serverTime' => $nowWib->format('H:i:s').' WIB',
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Appointment $appointment): Response
    {
        $user = $request->user();
        $isRegisteredVisitor = $user?->hasRole(RoleName::REGISTERED_VISITOR->value) ?? false;

        $visitorAppointment = null;

        if ($isRegisteredVisitor) {
            $appointment->loadMissing([
                'visitor',
                'service',
                'team',
                'staff',
                'assignmentLetter:id,assignable_id,assignable_type,file_name,file_size,created_at',
                'logs:id,appointment_id,previous_status,new_status,created_at',
                'leadershipCorrespondence:id,appointment_id,status,public_notes,public_response,submitted_at,decided_at',
            ]);

            $this->authorize('view', $appointment);

            $visitorAppointment = $this->visitorAppointmentPayload($appointment);
        } else {
            $appointment->loadMissing([
                'visitor.user:id,name,email',
                'service',
                'staff',
                'team',
                'assignedBy:id,name',
                'originalStaff',
                'resultRecorder:id,name',
                'assignmentLetter',
                'logs.actor',
                'logs.previousStaff',
                'logs.newStaff',
                'assignmentHistories.assignedBy:id,name',
                'assignmentHistories.previousTeam:id,code,name',
                'assignmentHistories.newTeam:id,code,name',
                'assignmentHistories.previousStaff:id,name',
                'assignmentHistories.newStaff:id,name',
                'leadershipCorrespondence',
            ]);

            $this->authorize('view', $appointment);

            $canViewCorrespondence = $appointment->leadershipCorrespondence !== null
                && ($user?->can('view', $appointment->leadershipCorrespondence) ?? false);

            if ($canViewCorrespondence) {
                $appointment->loadMissing(['leadershipCorrespondence.logs.actor']);
            } else {
                $appointment->unsetRelation('leadershipCorrespondence');
            }

            $appointment->setAttribute('schedule_changed', $appointment->hasChangedSchedule());
            $appointment->setAttribute('calendar_summary', $appointment->calendarSummary());
        }

        $isSecretaryPortal = $user && $user->hasRole(RoleName::LEADERSHIP_SECRETARY->value)
            && ! $user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);
        $isStaffPortal = $user && $user->hasRole(RoleName::STAFF->value)
            && ! $user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);
        $canViewVisitor = ! $isRegisteredVisitor
            && $appointment->visitor !== null
            && ($user?->can('view', $appointment->visitor) ?? false);
        $visitorDetailUrl = $canViewVisitor
            ? ($isStaffPortal
                ? route('staff-visitors.show', ['visitor' => $appointment->visitor, 'return_to' => $request->getRequestUri()])
                : route('visitors.show', ['visitor' => $appointment->visitor, 'return_to' => $request->getRequestUri()]))
            : null;
        $can = [
            'update' => $user?->can('update', $appointment) ?? false,
            'delete' => $user?->can('delete', $appointment) ?? false,
            'recordResult' => $user?->can('recordResult', $appointment) ?? false,
            'viewVisitor' => $canViewVisitor,
            'uploadLetter' => $user?->can('uploadLetter', $appointment) ?? false,
            'manageLetter' => $user?->can('canManageLetter', $appointment) ?? false,
            // Registered Visitors may cancel their own Pending/Approved
            // appointment even though update() is now Pending-gated.
            'cancel' => $user?->can('cancel', $appointment) ?? false,
            'assign' => ! $isRegisteredVisitor && ($user?->can('assign', $appointment) ?? false)
                && app(MeetingAssignmentService::class)->canAssign($appointment),
            'viewAssignmentHistory' => $user?->can('viewAssignmentHistory', $appointment) ?? false,
        ];

        // Workflow capabilities are exposed only when the transition is valid
        // for the current status AND the authenticated user is authorized to
        // perform it.
        //
        // Appointment workflow capabilities are derived from their dedicated
        // policy methods so staff and administrative actions remain distinct.
        // Cancellation is additionally available to a Registered Visitor who
        // owns the appointment (AppointmentPolicy::update is owner-based for
        // Registered Visitors, so can('update') reflects that).
        $canReview = $user?->can('review', $appointment) ?? false;
        $canReschedule = $user?->can('reschedule', $appointment) ?? false;
        $canMarkNoShow = $user?->can('markNoShow', $appointment) ?? false;
        $canStart = $user?->can('start', $appointment) ?? false;
        $canComplete = $user?->can('complete', $appointment) ?? false;
        $canMutate = $can['update'] || $can['cancel'];

        $staffIsValid = app(MeetingAssignmentService::class)->hasCompleteAssignment($appointment);

        $transitions = [
            'can_approve' => $canReview && $staffIsValid && in_array($appointment->status, ['Pending'], true),
            'can_dispose' => ($user?->can('dispose', $appointment) ?? false) && $appointment->status === 'Pending',
            'can_reject' => $canReview && in_array($appointment->status, ['Pending'], true),
            'can_cancel' => $canMutate && in_array($appointment->status, ['Pending', 'Approved'], true),
            'can_reschedule' => $canReschedule && in_array($appointment->status, ['Pending'], true),
            'can_no_show' => $canMarkNoShow && $appointment->status === 'Approved',
            'can_start' => $canStart
                && $appointment->status === 'Approved'
                && $appointment->started_at === null
                && $staffIsValid,
            'can_complete' => $canComplete && $staffIsValid && $appointment->status === 'In Progress',
        ];

        // Registered Visitors get a visitor-specific detail page
        $page = $isRegisteredVisitor
            ? 'appointments/visitor/show'
            : 'appointments/show';

        $isLeadershipCorrespondence = $appointment->isLeadershipCorrespondenceService();
        $correspondenceRecord = $isLeadershipCorrespondence
            ? ($appointment->relationLoaded('leadershipCorrespondence') ? $appointment->leadershipCorrespondence : $appointment->leadershipCorrespondence()->first())
            : null;

        return Inertia::render($page, [
            'appointment' => $visitorAppointment ?? $appointment,
            'is_leadership_correspondence' => $isLeadershipCorrespondence,
            'correspondence_id' => $correspondenceRecord?->id,
            'director_email' => $isSecretaryPortal ? $correspondenceRecord?->director_email : ($user?->hasRole(RoleName::ADMINISTRATOR->value) ? $correspondenceRecord?->director_email : null),
            'can_update_director_email' => ! $isRegisteredVisitor
                && $correspondenceRecord !== null
                && ($user?->can('updateDirectorEmail', $correspondenceRecord) ?? false),
            'milestones' => $isRegisteredVisitor ? [] : $this->meetingMilestoneService->forAppointment($appointment),
            'disposition_staff' => ($transitions['can_dispose'] && $appointment->service !== null && $user?->staff !== null)
                ? $appointment->service->staff()->active()->whereKeyNot($user->staff->id)->orderBy('name')->get(['staff.id', 'staff.name'])
                : [],
            'transitions' => $transitions,
            'can' => $can,
            'assignment' => $isRegisteredVisitor ? null : [
                'team_id' => $appointment->team_id,
                'staff_id' => $appointment->staff_id,
                'assigned_at' => $appointment->assigned_at,
                'team' => $appointment->team?->only(['id', 'code', 'name']),
                'staff' => $appointment->staff?->only(['id', 'name']),
                'assigned_by' => $appointment->assignedBy?->only(['id', 'name']),
            ],
            'assignmentHistories' => ! $isRegisteredVisitor && $can['viewAssignmentHistory']
                ? $appointment->assignmentHistories->map(fn ($history) => [
                    'id' => $history->id,
                    'action' => $history->action,
                    'reason' => $history->reason,
                    'assigned_at' => $history->created_at,
                    'assigned_by' => $history->assignedBy?->only(['id', 'name']),
                    'previous_team' => $history->previousTeam?->only(['id', 'code', 'name']),
                    'new_team' => $history->newTeam?->only(['id', 'code', 'name']),
                    'previous_staff' => $history->previousStaff?->only(['id', 'name']),
                    'new_staff' => $history->newStaff?->only(['id', 'name']),
                ])->values()
                : [],
            'visitorDetailUrl' => $visitorDetailUrl,
            'layout_variant' => $isSecretaryPortal ? 'secretary' : ($isStaffPortal ? 'staff' : ($user?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function visitorAppointmentPayload(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'scheduled_at' => $appointment->scheduled_at,
            'original_scheduled_at' => $appointment->hasChangedSchedule() ? $appointment->original_scheduled_at : null,
            'schedule_changed' => $appointment->hasChangedSchedule(),
            'started_at' => $appointment->started_at,
            'completed_at' => $appointment->completed_at,
            'purpose' => $appointment->purpose,
            'description' => $appointment->description,
            'status' => $appointment->status,
            'rejection_reason' => $appointment->rejection_reason,
            'rescheduled_to' => $appointment->rescheduled_to,
            'meeting_result' => $appointment->meeting_result,
            'follow_up' => $appointment->follow_up,
            'follow_up_status' => $appointment->follow_up_status,
            'result_recorded_at' => $appointment->result_recorded_at,
            'created_at' => $appointment->created_at,
            'updated_at' => $appointment->updated_at,
            'service' => $appointment->service?->only(['id', 'code', 'name']),
            'assignment_letter' => $appointment->assignmentLetter?->only(['id', 'file_name', 'file_size', 'created_at']),
            'has_feedback' => $appointment->feedback()->exists(),
            'timeline' => $appointment->logs->map(fn ($log): array => [
                'status' => $log->new_status,
                'created_at' => $log->created_at,
            ])->values(),
            'leadership_correspondence' => $appointment->leadershipCorrespondence?->only([
                'status', 'public_notes', 'public_response', 'submitted_at', 'decided_at',
            ]),
        ];
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Appointment $appointment): Response
    {
        $this->authorize('update', $appointment);

        $user = $request->user();

        // Registered Visitors edit their own Pending appointment on a visitor
        // page; they never see the admin edit form.
        if ($user && $user->hasRole('Registered Visitor')) {
            return Inertia::render('appointments/visitor/edit', [
                'appointment' => $appointment->only(['id', 'service_id', 'scheduled_at', 'purpose', 'description']),
                'services' => Service::active()->orderBy('name')->get(['id', 'code', 'name']),
                'can' => [
                    'update' => $user?->can('update', $appointment) ?? false,
                ],
            ]);
        }

        $validated = $request->validate(['service_id' => ['sometimes', 'required', 'uuid', 'exists:services,id']]);
        $service = Service::findOrFail($validated['service_id'] ?? $appointment->service_id);
        $validation = app(AssignmentValidationService::class);
        $staffCandidates = $validation->candidates($service);

        return Inertia::render('appointments/edit', [
            'appointment' => $appointment,
            'staff' => $staffCandidates->map->only(['id', 'name', 'email']),
            'defaultStaffId' => $validation->defaultCandidate($service, $staffCandidates)?->id,
            'services' => Service::active()->orderBy('name')->get(['id', 'code', 'name']),
            'layout_variant' => $user?->hasRole(RoleName::STAFF->value) ? 'staff' : ($user?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        try {
            $this->appointmentService->update($appointment, $request->validated(), $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('appointments.index')
            ->with('success', 'Janji temu berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('delete', $appointment);

        $this->appointmentService->delete($appointment);

        return redirect()
            ->route('appointments.index')
            ->with('success', 'Janji temu berhasil dihapus.');
    }

    public function dispose(DisposeAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        abort_unless($request->user()->staff?->id === $appointment->staff_id, 403);

        $targetStaff = Staff::active()->findOrFail($request->validated('target_staff_id'));

        try {
            $this->workflowService->dispose(
                $appointment,
                $targetStaff,
                $request->validated('disposition_note'),
                $request->user(),
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('appointments.index')->with('success', 'Janji temu berhasil didisposisikan.');
    }

    /**
     * Approve the appointment.
     */
    public function approve(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('review', $appointment);

        $validated = $request->validate([
            'director_email' => ['sometimes', 'nullable', 'string', 'email:rfc,filter', 'max:255'],
        ]);

        try {
            $this->workflowService->approve(
                $appointment,
                actor: $request->user(),
                directorEmail: $validated['director_email'] ?? null,
                hasDirectorEmail: $request->has('director_email'),
            );
            $this->notificationService->markRelatedRead($request->user(), route('appointments.show', $appointment));
            if ($appointment->leadershipCorrespondence !== null) {
                $this->notificationService->markRelatedRead($request->user(), route('leadership-correspondences.show', $appointment->leadershipCorrespondence));
            }
        } catch (\InvalidArgumentException|\OverflowException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Janji temu disetujui.');
    }

    /**
     * Reject the appointment.
     */
    public function reject(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('review', $appointment);

        $reason = $request->input('reason');
        if (empty($reason)) {
            return redirect()->back()->with('error', 'Alasan penolakan wajib diisi.');
        }

        try {
            $this->workflowService->reject($appointment, $reason, actor: $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Janji temu ditolak.');
    }

    /**
     * Cancel the appointment.
     */
    public function cancel(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('cancel', $appointment);

        try {
            $this->workflowService->cancel($appointment, $request->input('remarks'), actor: $request->user());
            app(LeadershipCorrespondenceService::class)->cancelFor($appointment);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Janji temu dibatalkan.');
    }

    /**
     * Reschedule the appointment.
     */
    public function reschedule(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('reschedule', $appointment);

        $validated = $request->validate([
            'scheduled_at' => ['required', 'date', 'after:now', new AppointmentScheduleDay, new NotDuringBreakTime],
        ], [
            'scheduled_at.required' => 'Jadwal baru wajib diisi.',
            'scheduled_at.after' => 'Jadwal harus setelah waktu sekarang.',
        ]);

        try {
            $this->workflowService->reschedule($appointment, $validated['scheduled_at'], $request->input('remarks'), actor: $request->user());
            $this->notificationService->markRelatedRead($request->user(), route('appointments.show', $appointment));
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Janji temu dijadwal ulang.');
    }

    /**
     * Mark the appointment as No Show.
     */
    public function markNoShow(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('markNoShow', $appointment);

        try {
            $this->workflowService->markNoShow($appointment, $request->input('remarks'), actor: $request->user());
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Janji temu ditandai sebagai No Show.');
    }

    /**
     * Start the appointment meeting (In Progress).
     */
    public function start(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('start', $appointment);

        try {
            $this->workflowService->start($appointment, $request->input('remarks'), actor: $request->user());
            $this->notificationService->markRelatedRead($request->user(), route('appointments.show', $appointment));
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Pertemuan janji temu telah dimulai.');
    }

    public function recordResult(ServiceResultRequest $request, Appointment $appointment): RedirectResponse
    {
        $appointment->update([
            ...$request->validated(),
            'result_recorded_at' => now(),
            'result_recorded_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Hasil pelayanan berhasil dicatat.');
    }

    /**
     * Complete the appointment meeting.
     */
    public function complete(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('complete', $appointment);

        try {
            $this->workflowService->complete($appointment, $request->input('remarks'), actor: $request->user());
            $this->notificationService->markRelatedRead($request->user(), route('appointments.show', $appointment));
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Pertemuan janji temu telah selesai. Feedback telah diaktifkan untuk pengunjung.');
    }

    /**
     * Upload assignment letter for the appointment.
     */
    public function uploadLetter(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('uploadLetter', $appointment);

        $request->validate([
            'letter' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        try {
            $letter = $this->letterService->upload($appointment, $request->file('letter'));

            $fileSizeKb = round($letter->file_size / 1024, 1);
            AppointmentLog::create([
                'appointment_id' => $appointment->id,
                'previous_status' => $appointment->status,
                'new_status' => $appointment->status,
                'remarks' => "Surat tugas diunggah: {$letter->file_name} ({$fileSizeKb} KB)",
                'actor_type' => $request->user() ? get_class($request->user()) : null,
                'actor_id' => $request->user()?->id,
            ]);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Surat tugas berhasil diunggah.');
    }

    /**
     * Download the appointment's assignment letter.
     */
    public function downloadLetter(Request $request, Appointment $appointment): BinaryFileResponse|RedirectResponse
    {
        return $this->letterResponse($appointment, true);
    }

    public function previewLetter(Request $request, Appointment $appointment): BinaryFileResponse|RedirectResponse
    {
        return $this->letterResponse($appointment, false);
    }

    private function letterResponse(Appointment $appointment, bool $download): BinaryFileResponse|RedirectResponse
    {
        $this->authorize('view', $appointment);

        $letter = $appointment->assignmentLetter;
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

    /**
     * Delete assignment letter from the appointment.
     */
    public function deleteLetter(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('canManageLetter', $appointment);

        $letter = $appointment->assignmentLetter;
        if (! $letter) {
            return redirect()->back()->with('error', 'Tidak ada surat tugas untuk dihapus.');
        }

        $this->letterService->delete($letter);

        return redirect()->back()->with('success', 'Surat tugas berhasil dihapus.');
    }
}
