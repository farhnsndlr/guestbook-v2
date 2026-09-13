<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Exports\VisitorExport;
use App\Http\Requests\Visitor\IndexVisitorRequest;
use App\Http\Requests\Visitor\StoreVisitorRequest;
use App\Http\Requests\Visitor\UpdateVisitorRequest;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Staff;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\VisitorManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class VisitorController extends Controller
{
    public function __construct(
        protected VisitorManagementService $visitorService,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(IndexVisitorRequest $request): Response
    {
        $filters = $request->validated();
        $visitors = $this->visitorService->list($filters, 10);

        if (! ($request->user()?->hasPermissionTo(PermissionName::VISITORS_EDIT->value) ?? false)) {
            $visitors = $this->visitorService->withoutIdentityFields($visitors);
        }

        return Inertia::render('visitors/index', [
            'visitors' => $visitors,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'sort_by' => $filters['sort_by'] ?? 'name',
                'sort_direction' => $filters['sort_direction'] ?? 'asc',
                'is_active' => $filters['is_active'] ?? '',
                'start_date' => $filters['start_date'] ?? '',
                'end_date' => $filters['end_date'] ?? '',
            ],
            'can' => [
                'create' => $request->user()?->can('create', Visitor::class) ?? false,
                'update' => $request->user()?->hasPermissionTo(PermissionName::VISITORS_EDIT->value) ?? false,
                'delete' => $request->user()?->hasPermissionTo(PermissionName::VISITORS_DELETE->value) ?? false,
                'viewIdentity' => $request->user()?->hasPermissionTo(PermissionName::VISITORS_EDIT->value) ?? false,
            ],
            'layout_variant' => $request->user()?->hasRole(RoleName::STAFF->value) ? 'staff' : ($request->user()?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin'),
        ]);
    }

    public function export(IndexVisitorRequest $request): BinaryFileResponse
    {
        $filters = $request->validated();
        $filename = ($filters['start_date'] ?? null) || ($filters['end_date'] ?? null)
            ? 'Pengunjung_'.($filters['start_date'] ?? 'awal').'_'.($filters['end_date'] ?? 'sekarang').'.xlsx'
            : 'Pengunjung_Semua_Data.xlsx';

        return Excel::download(new VisitorExport(
            $this->visitorService->exportRows($filters),
            $filters['start_date'] ?? null,
            $filters['end_date'] ?? null,
        ), $filename);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): Response
    {
        $this->authorize('create', Visitor::class);

        return Inertia::render('visitors/create', [
            'layout_variant' => $request->user()?->hasRole(RoleName::STAFF->value) ? 'staff' : ($request->user()?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin'),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreVisitorRequest $request): RedirectResponse
    {
        $existingVisitor = $this->visitorService->findByEmail($request->validated('email'));
        $visitor = $this->visitorService->create($request->validated());

        return redirect()
            ->route('visitors.show', $visitor)
            ->with('success', $existingVisitor
                ? 'Pengunjung sudah terdaftar. Data dengan email ini sudah tersedia.'
                : 'Pengunjung berhasil ditambahkan.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Visitor $visitor): Response
    {
        $this->authorize('view', $visitor);

        $staffId = $this->restrictedStaffId($request);

        if ($staffId === null) {
            $visitor->load(['user']);
        } else {
            $visitor->makeHidden([
                'user_id',
                'identification_type',
                'identification_number',
            ]);
        }

        $appointmentsQuery = Appointment::where('visitor_id', $visitor->id)
            ->orderByDesc('scheduled_at')
            ->orderByDesc('id')
            ->with([
                'staff:id,name',
                'service:id,code,name',
                'resultRecorder:id,name',
            ]);

        if ($staffId !== null) {
            $appointmentsQuery->where('staff_id', $staffId);
        }

        $appointmentCount = (clone $appointmentsQuery)->count();
        $appointments = $appointmentsQuery
            ->paginate(5, ['*'], 'appointments_page')
            ->withQueryString();

        $visitsQuery = Visit::where('visitor_id', $visitor->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->with([
                'staff:id,name',
                'service:id,name',
                'resultRecorder:id,name',
                'feedback:id,visit_id,rating,comment,submitted_at',
            ]);

        if ($staffId !== null) {
            $visitsQuery->where('staff_id', $staffId);
        }

        $visitCount = (clone $visitsQuery)->count();
        $visits = $visitsQuery
            ->paginate(5, ['*'], 'visits_page')
            ->withQueryString();

        $feedbackQuery = Feedback::whereHas('visit', function ($q) use ($staffId, $visitor) {
            $q->where('visitor_id', $visitor->id);

            if ($staffId !== null) {
                $q->where('staff_id', $staffId);
            }
        })
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->with([
                'visit.service:id,name',
                'visit.staff:id,name',
            ]);

        $feedbackCount = (clone $feedbackQuery)->count();
        $feedback = $feedbackQuery
            ->paginate(5, ['*'], 'feedback_page')
            ->withQueryString();

        return Inertia::render('visitors/show', [
            'visitor' => $visitor,
            'appointments' => $appointments,
            'visits' => $visits,
            'feedback' => $feedback,
            'summary' => [
                'visits' => $visitCount,
                'appointments' => $appointmentCount,
                'feedback' => $feedbackCount,
            ],
            'active_tab' => $request->string('active_tab')->value() ?: 'visits',
            'can' => [
                'update' => $request->user()?->can('update', $visitor) ?? false,
                'delete' => $request->user()?->can('delete', $visitor) ?? false,
                // Identity fields are sensitive; only data-entry-capable roles
                // (those holding VISITORS_EDIT) may view them. Staff are read-only
                // on the directory and must not see NIK/NUPTK.
                'viewIdentity' => $request->user()?->hasPermissionTo(PermissionName::VISITORS_EDIT->value) ?? false,
            ],
            'layout_variant' => $request->user()?->hasRole(RoleName::STAFF->value) ? 'staff' : ($request->user()?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin'),
            'index_url' => $this->internalReturnTo($request) ?? route('visitors.index', absolute: false),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Visitor $visitor): Response
    {
        $this->authorize('update', $visitor);

        return Inertia::render('visitors/edit', [
            'visitor' => $visitor,
            'layout_variant' => $request->user()?->hasRole(RoleName::STAFF->value) ? 'staff' : ($request->user()?->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateVisitorRequest $request, Visitor $visitor): RedirectResponse
    {
        $this->visitorService->update($visitor, $request->validated());

        return redirect()
            ->route('visitors.index')
            ->with('success', 'Pengunjung berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Visitor $visitor): RedirectResponse
    {
        $this->authorize('delete', $visitor);

        try {
            $this->visitorService->delete($visitor);
        } catch (\InvalidArgumentException $e) {
            return redirect()
                ->back()
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('visitors.index')
            ->with('success', 'Pengunjung berhasil dihapus.');
    }

    /**
     * Return the linked Staff profile ID only for a Staff-only portal user.
     * Global administrative roles remain unscoped.
     */
    private function internalReturnTo(Request $request): ?string
    {
        $path = $request->string('return_to')->value();

        if (! str_starts_with($path, '/') || str_starts_with($path, '//') || parse_url($path, PHP_URL_HOST) !== null) {
            return null;
        }

        return $path;
    }

    private function restrictedStaffId(Request $request): ?string
    {
        $user = $request->user();

        if (! $user
            || ! $user->hasRole(RoleName::STAFF->value)
            || $user->hasAnyRole([
                RoleName::ADMINISTRATOR->value,
                RoleName::FRONT_OFFICE->value,
            ])) {
            return null;
        }

        return Staff::query()
            ->where('user_id', $user->id)
            ->first(['id'])
            ?->id;
    }
}
