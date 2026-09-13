<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Http\Requests\Visitor\IndexStaffVisitorRequest;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Visit;
use App\Models\Visitor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffVisitorController extends Controller
{
    public function index(IndexStaffVisitorRequest $request): Response
    {
        $staff = $request->user()?->staff;
        $filters = $request->validated();
        $sortBy = $filters['sort_by'] ?? 'last_activity_at';
        $sortDirection = ($filters['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $lastActivityExpression = <<<'SQL'
CASE
    WHEN last_visit_at IS NULL THEN last_appointment_at
    WHEN last_appointment_at IS NULL THEN last_visit_at
    WHEN last_visit_at >= last_appointment_at THEN last_visit_at
    ELSE last_appointment_at
END
SQL;

        $query = Visitor::query()
            ->select(['visitors.id', 'visitors.user_id', 'visitors.name', 'visitors.email', 'visitors.phone', 'visitors.institution_name', 'visitors.is_active'])
            ->with('user:id,name,email')
            ->when($staff === null, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($staff !== null, fn (Builder $query) => $this->assignedTo($query, $staff->id))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(function (Builder $query) use ($search) {
                $query->where('visitors.name', 'like', "%{$search}%")
                    ->orWhere('visitors.phone', 'like', "%{$search}%")
                    ->orWhere('visitors.email', 'like', "%{$search}%")
                    ->orWhere('visitors.institution_name', 'like', "%{$search}%")
                    ->orWhereHas('user', fn (Builder $userQuery) => $userQuery->where('email', 'like', "%{$search}%"));
            }));

        if ($staff !== null) {
            $query->selectSub(
                Visit::query()->selectRaw('MAX(COALESCE(arrived_at, created_at))')->whereColumn('visitor_id', 'visitors.id')->where('staff_id', $staff->id),
                'last_visit_at',
            )->selectSub(
                Appointment::query()->selectRaw('MAX(scheduled_at)')->whereColumn('visitor_id', 'visitors.id')->where('staff_id', $staff->id),
                'last_appointment_at',
            );
        }

        if ($sortBy === 'name') {
            $query->orderBy('visitors.name', $sortDirection);
        } else {
            $query
                ->orderByRaw('(last_visit_at IS NULL AND last_appointment_at IS NULL) ASC')
                ->orderByRaw("{$lastActivityExpression} {$sortDirection}");
        }

        $visitors = $query->orderBy('visitors.id')->distinct()->paginate(10)->withQueryString();
        $visitors->through(function (Visitor $visitor): Visitor {
            $lastVisitAt = $visitor->getAttribute('last_visit_at');
            $lastAppointmentAt = $visitor->getAttribute('last_appointment_at');

            if ($lastVisitAt === null && $lastAppointmentAt === null) {
                $visitor->setAttribute('last_activity_at', null);
                $visitor->setAttribute('last_activity_type', null);
            } elseif ($lastAppointmentAt === null || ($lastVisitAt !== null && $lastVisitAt >= $lastAppointmentAt)) {
                $visitor->setAttribute('last_activity_at', $lastVisitAt);
                $visitor->setAttribute('last_activity_type', 'visit');
            } else {
                $visitor->setAttribute('last_activity_at', $lastAppointmentAt);
                $visitor->setAttribute('last_activity_type', 'appointment');
            }

            $visitor->offsetUnset('last_visit_at');
            $visitor->offsetUnset('last_appointment_at');

            return $visitor;
        });

        return Inertia::render('staff-visitors/index', [
            'visitors' => $visitors,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'sort_by' => $sortBy,
                'sort_direction' => $sortDirection,
            ],
            'layout_variant' => 'staff',
        ]);
    }

    public function show(Request $request, Visitor $visitor): Response
    {
        $user = $request->user();
        abort_unless($user?->hasRole(RoleName::STAFF->value) && $user->hasPermissionTo(PermissionName::VISITORS_VIEW->value), 403);
        $staff = $user->staff;
        abort_if($staff === null, 404);
        abort_unless($this->assignedTo(Visitor::query()->whereKey($visitor), $staff->id)->exists(), 404);

        $visitor->loadMissing('user:id,name,email');
        $visitor->setVisible(['id', 'name', 'gender', 'phone', 'email', 'contact_email', 'address', 'institution_name', 'is_active']);
        $appointmentsQuery = Appointment::query()->where('visitor_id', $visitor->id)->where('staff_id', $staff->id)->with(['staff:id,name', 'service:id,code,name', 'resultRecorder:id,name'])->latest('scheduled_at')->latest('id');
        $visitsQuery = Visit::query()->where('visitor_id', $visitor->id)->where('staff_id', $staff->id)->with(['staff:id,name', 'service:id,name', 'resultRecorder:id,name', 'feedback:id,visit_id,rating,comment,submitted_at'])->latest('created_at')->latest('id');
        $feedbackQuery = Feedback::query()->where(function (Builder $query) use ($staff, $visitor) {
            $query->whereHas('visit', fn (Builder $query) => $query->where('visitor_id', $visitor->id)->where('staff_id', $staff->id))
                ->orWhereHas('appointment', fn (Builder $query) => $query->where('visitor_id', $visitor->id)->where('staff_id', $staff->id));
        })->with(['visit.service:id,name', 'visit.staff:id,name', 'appointment.service:id,name', 'appointment.staff:id,name'])->latest('submitted_at')->latest('id');

        return Inertia::render('visitors/show', [
            'visitor' => $visitor,
            'appointments' => $appointmentsQuery->paginate(5, ['*'], 'appointments_page')->withQueryString(),
            'visits' => $visitsQuery->paginate(5, ['*'], 'visits_page')->withQueryString(),
            'feedback' => $feedbackQuery->paginate(5, ['*'], 'feedback_page')->withQueryString(),
            'summary' => ['visits' => (clone $visitsQuery)->count(), 'appointments' => (clone $appointmentsQuery)->count(), 'feedback' => (clone $feedbackQuery)->count()],
            'active_tab' => $request->string('active_tab')->value() ?: 'visits',
            'can' => ['update' => false, 'delete' => false, 'viewIdentity' => false],
            'layout_variant' => 'staff',
            'index_url' => $this->returnTo($request),
        ]);
    }

    /** @param Builder<Visitor> $query */
    private function assignedTo(Builder $query, string $staffId): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereHas('visits', fn (Builder $query) => $query->where('staff_id', $staffId))
            ->orWhereHas('appointments', fn (Builder $query) => $query->where('staff_id', $staffId)));
    }

    private function returnTo(Request $request): string
    {
        $returnTo = $request->string('return_to')->value();

        return $this->isInternalPath($returnTo) ? $returnTo : route('staff-visitors.index', absolute: false);
    }

    private function isInternalPath(string $path): bool
    {
        return str_starts_with($path, '/')
            && ! str_starts_with($path, '//')
            && parse_url($path, PHP_URL_HOST) === null;
    }
}
