<?php

namespace App\Http\Controllers;

use App\Enums\RoleName;
use App\Http\Requests\Queue\IndexQueueRequest;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class QueueController extends Controller
{
    public function index(IndexQueueRequest $request): Response
    {
        $this->authorize('viewAny', Visit::class);

        $filters = $request->validated();
        $date = $filters['date'] ?? today(config('app.timezone'))->toDateString();
        $user = $request->user();
        $isStaff = $user->hasRole(RoleName::STAFF->value)
            && ! $user->hasAnyRole([RoleName::ADMINISTRATOR->value, RoleName::FRONT_OFFICE->value]);
        $staffId = $isStaff ? $user->staff?->id : ($filters['staff_id'] ?? null);

        $visits = DB::table('visits')
            ->join('visitors', 'visitors.id', '=', 'visits.visitor_id')
            ->leftJoin('services', 'services.id', '=', 'visits.service_id')
            ->leftJoin('staff', 'staff.id', '=', 'visits.staff_id')
            ->whereNull('visits.deleted_at')
            ->whereNull('visits.appointment_id')
            ->where(function ($query) use ($date): void {
                $query->whereDate('visits.queue_date', $date)
                    ->orWhere(function ($pending) use ($date): void {
                        $pending->whereNull('visits.ticket_number')->whereBetween('visits.arrived_at', [
                            CarbonImmutable::parse($date, 'Asia/Jakarta')->startOfDay()->utc(),
                            CarbonImmutable::parse($date, 'Asia/Jakarta')->endOfDay()->utc(),
                        ]);
                    });
            })
            ->selectRaw("visits.id, 'visit' as record_type, visits.queue_type, visits.queue_number, visits.ticket_number, visitors.name as visitor_name, services.name as service_name, staff.name as staff_name, visits.arrived_at as operational_at, visits.visit_status as status, visits.staff_id");

        $appointments = DB::table('appointments')
            ->join('visitors', 'visitors.id', '=', 'appointments.visitor_id')
            ->leftJoin('services', 'services.id', '=', 'appointments.service_id')
            ->leftJoin('staff', 'staff.id', '=', 'appointments.staff_id')
            ->whereNull('appointments.deleted_at')
            ->whereDate('appointments.scheduled_at', $date)
            ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')
                ->from('visits')
                ->whereColumn('visits.appointment_id', 'appointments.id')
                ->whereNull('visits.deleted_at'))
            ->selectRaw("appointments.id, 'appointment' as record_type, 'appointment' as queue_type, NULL as queue_number, appointments.ticket_number, visitors.name as visitor_name, services.name as service_name, staff.name as staff_name, appointments.scheduled_at as operational_at, appointments.status as status, appointments.staff_id");

        foreach ([$visits, $appointments] as $query) {
            $this->applyScopeAndFilters($query, $filters, $staffId, $isStaff);
        }

        $combined = $visits->unionAll($appointments);
        $results = DB::query()->fromSub($combined, 'queue_items');
        $summaryQuery = clone $results;
        if ($status = $filters['status'] ?? null) {
            if ($status === 'Belum Check-in') {
                $results->where('record_type', 'appointment')->whereIn('status', ['Pending', 'Approved', 'Rescheduled']);
            } else {
                $results->where('status', $status);
            }
        }
        $summary = [
            'total' => (clone $summaryQuery)->count(),
            'waiting' => (clone $summaryQuery)->whereIn('status', ['Created', 'Verified', 'Waiting', 'Checked-in'])->count(),
            'in_service' => (clone $summaryQuery)->whereIn('status', ['In Service', 'In Progress'])->count(),
            'completed' => (clone $summaryQuery)->where('status', 'Completed')->count(),
            'cancelled' => (clone $summaryQuery)->whereIn('status', ['Cancelled', 'Rejected', 'No Show'])->count(),
        ];

        $queues = $results
            ->orderByRaw("CASE WHEN status IN ('In Service', 'In Progress') THEN 0 WHEN status IN ('Created', 'Verified', 'Waiting', 'Checked-in') THEN 1 WHEN record_type = 'appointment' AND status IN ('Pending', 'Approved', 'Rescheduled') THEN 2 ELSE 3 END")
            ->orderByRaw('CASE WHEN queue_number IS NULL THEN 1 ELSE 0 END')
            ->orderBy('queue_number')
            ->orderBy('operational_at')
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        $visitModels = Visit::query()->with('team')->whereIn('id', collect($queues->items())->where('record_type', 'visit')->pluck('id'))->get()->keyBy('id');
        $appointmentModels = Appointment::query()->with(['team', 'visit'])->whereIn('id', collect($queues->items())->where('record_type', 'appointment')->pluck('id'))->get()->keyBy('id');
        $queues->through(function (object $item) use ($user, $visitModels, $appointmentModels): array {
            $visit = $visitModels->get($item->id);
            $appointment = $appointmentModels->get($item->id);
            $isTerminal = in_array($item->status, ['Completed', 'Cancelled', 'Rejected', 'No Show'], true);

            return [
                'id' => $item->id,
                'record_type' => $item->record_type,
                'number' => $visit?->queueLabel() ?? ($appointment?->ticketNumber() ?? '—'),
                'visitor_name' => $item->visitor_name,
                'type' => $item->queue_type,
                'service_name' => $item->service_name ?? '—',
                'staff_name' => $item->staff_name ?? '—',
                'operational_at' => $item->operational_at,
                'status' => $item->record_type === 'appointment' && ! $isTerminal ? 'Belum Check-in' : $item->status,
                'is_terminal' => $isTerminal,
                'detail_url' => $visit ? route('visits.show', $visit) : route('appointments.show', $appointment),
                'can_verify' => $visit?->visit_status === 'Created' && $user->can('reception', $visit),
                'can_start' => $visit !== null && in_array($visit->visit_status, ['Verified', 'Checked-in', 'Waiting'], true) && $user->can('service', $visit),
                'can_complete' => $visit?->visit_status === 'In Service' && $user->can('service', $visit),
            ];
        });

        return Inertia::render('queues/index', [
            'queues' => $queues,
            'summary' => $summary,
            'filters' => [
                'date' => $date,
                'search' => $filters['search'] ?? '',
                'type' => $filters['type'] ?? '',
                'service_id' => $filters['service_id'] ?? '',
                'staff_id' => $isStaff ? '' : ($filters['staff_id'] ?? ''),
                'status' => $filters['status'] ?? '',
            ],
            'services' => Service::active()->orderBy('name')->get(['id', 'name']),
            'staff' => $isStaff ? [] : Staff::active()->orderBy('name')->get(['id', 'name']),
            'can_filter_staff' => ! $isStaff,
            'layout_variant' => $isStaff ? 'staff' : ($user->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin'),
        ]);
    }

    /** @param array<string, mixed> $filters */
    private function applyScopeAndFilters(Builder $query, array $filters, ?string $staffId, bool $isStaff): void
    {
        if ($isStaff && $staffId === null) {
            $query->whereRaw('1 = 0');
        } elseif ($staffId !== null) {
            $query->where($query->from.'.staff_id', $staffId);
        }

        if ($search = $filters['search'] ?? null) {
            $query->where('visitors.name', 'like', "%{$search}%");
        }
        if ($serviceId = $filters['service_id'] ?? null) {
            $query->where($query->from.'.service_id', $serviceId);
        }
        if ($type = $filters['type'] ?? null) {
            if ($query->from === 'visits') {
                $query->where('visits.queue_type', $type);
            } elseif ($type !== 'appointment') {
                $query->whereRaw('1 = 0');
            }
        }
    }
}
