<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\LeadershipCorrespondenceStatus;
use App\Enums\PermissionName;
use App\Enums\ServiceWorkflowType;
use App\Enums\VisitSource;
use App\Enums\VisitStatus;
use App\Models\Appointment;
use App\Models\LeadershipCorrespondence;
use App\Models\LeadershipCorrespondenceLog;
use App\Services\LeadershipServiceAvailabilityService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SecretaryDashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', LeadershipCorrespondence::class);

        $validated = $request->validate([
            'period' => ['nullable', 'string', 'in:all,this_month,30_days,7_days,today'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $period = $validated['period'] ?? 'all';
        $now = Carbon::now('Asia/Jakarta');
        $activeDate = $validated['date'] ?? $now->toDateString();

        $stats = $this->calculateStatistics($period, $now);

        $availabilityService = app(LeadershipServiceAvailabilityService::class);
        $todayAvailability = $availabilityService->getForDate($now->toDateString());
        $secretaryStaffId = $request->user()?->relationLoaded('staff')
            ? $request->user()?->staff?->id
            : $request->user()?->staff()->value('id');

        // Action required: permohonan yang membutuhkan tindakan sekretaris
        $actionRequired = LeadershipCorrespondence::query()
            ->with([
                'visit.visitor:id,name,institution_name',
                'visit.service:id,name',
                'visit.staff:id,name',
                'appointment.visitor:id,name,institution_name',
                'appointment.service:id,name',
                'appointment.staff:id,name',
                'appointment.team:id,code,name',
            ])
            ->where(function ($query) use ($secretaryStaffId): void {
                $query->where(function ($appointmentQuery): void {
                    $appointmentQuery->whereHas('appointment', function ($q): void {
                        $q->whereIn('status', [
                            AppointmentStatus::PENDING->value,
                            AppointmentStatus::APPROVED->value,
                            AppointmentStatus::IN_PROGRESS->value,
                            AppointmentStatus::RESCHEDULED->value,
                        ]);
                    });
                })->orWhereHas('visit', function ($visitQuery) use ($secretaryStaffId): void {
                    $visitQuery->whereIn('visit_status', [
                        VisitStatus::VERIFIED->value,
                        VisitStatus::CHECKED_IN->value,
                        VisitStatus::WAITING->value,
                        VisitStatus::IN_SERVICE->value,
                    ])->when($secretaryStaffId !== null, function ($assignedQuery) use ($secretaryStaffId): void {
                        $assignedQuery->orWhere(function ($createdAssignedQuery) use ($secretaryStaffId): void {
                            $createdAssignedQuery->where('visit_status', VisitStatus::CREATED->value)
                                ->where('visit_source', VisitSource::WALK_IN->value)
                                ->whereNull('appointment_id')
                                ->where('staff_id', $secretaryStaffId)
                                ->whereNotNull('assigned_by')
                                ->whereNotNull('assigned_at')
                                ->whereHas('team', fn ($teamQuery) => $teamQuery->where('code', 'SEKPRI'));
                        });
                    });
                });
            })
            ->latest('submitted_at')
            ->take(8)
            ->get();

        // Latest submissions (compact list)
        $latest = LeadershipCorrespondence::query()
            ->with([
                'visit.visitor:id,name,institution_name',
                'visit.service:id,name',
                'visit.staff:id,name',
                'appointment.visitor:id,name,institution_name',
                'appointment.service:id,name',
                'appointment.staff:id,name',
                'appointment.team:id,code,name',
            ])
            ->latest('submitted_at')
            ->take(8)
            ->get();

        // Pertemuan / Agenda yang relevan untuk pimpinan
        $meetings = Appointment::query()
            ->where(function ($q) {
                $q->whereHas('service', fn ($sq) => $sq->where('workflow_type', ServiceWorkflowType::LeadershipCorrespondence))
                    ->orWhereHas('leadershipCorrespondence');
            })
            ->with([
                'visitor:id,name,institution_name',
                'service:id,name',
                'staff:id,name',
                'leadershipCorrespondence:id,appointment_id,status',
            ])
            ->whereNotNull('scheduled_at')
            ->orderBy('scheduled_at')
            ->get()
            ->map(fn ($apt) => [
                'id' => $apt->id,
                'scheduled_at' => $apt->scheduled_at?->timezone('Asia/Jakarta')->toIso8601String(),
                'date' => $apt->scheduled_at?->timezone('Asia/Jakarta')->toDateString(),
                'time' => $apt->scheduled_at?->timezone('Asia/Jakarta')->format('H:i'),
                'status' => $apt->status,
                'purpose' => $apt->purpose,
                'visitor_name' => $apt->visitor?->name,
                'institution' => $apt->visitor?->institution_name,
                'service_name' => $apt->service?->name,
                'correspondence_id' => $apt->leadershipCorrespondence?->id,
                'correspondence_status' => $apt->leadershipCorrespondence?->status?->value,
            ]);

        // Aktivitas terbaru
        $recentActivities = LeadershipCorrespondenceLog::query()
            ->with([
                'actor:id,name',
                'correspondence.visit.visitor:id,name',
                'correspondence.appointment.visitor:id,name',
            ])
            ->latest('created_at')
            ->take(6)
            ->get()
            ->map(fn ($log) => [
                'id' => $log->id,
                'event' => $log->event,
                'from_status' => $log->from_status,
                'to_status' => $log->to_status,
                'actor_name' => $log->actor?->name ?? 'Sistem',
                'visitor_name' => $log->correspondence?->appointment?->visitor?->name ?? $log->correspondence?->visit?->visitor?->name ?? 'Pengunjung',
                'correspondence_id' => $log->leadership_correspondence_id,
                'created_at' => $log->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i'),
            ]);

        $isActive = $todayAvailability?->status === 'active';
        $openedBy = $todayAvailability?->opener?->name ?? $todayAvailability?->activator?->name;
        $openedAt = $todayAvailability?->opened_at?->timezone('Asia/Jakarta')->format('d M Y H:i')
            ?? $todayAvailability?->activated_at?->timezone('Asia/Jakarta')->format('d M Y H:i');

        $leadershipServiceProp = [
            'active' => $isActive,
            'is_active' => $isActive,
            'status' => $todayAvailability?->status ?? 'inactive',
            'opened_by' => $openedBy,
            'activated_by' => $openedBy,
            'opened_at' => $openedAt,
            'activated_at' => $openedAt,
            'can_manage' => $request->user()->can(PermissionName::LeadershipCorrespondenceManage->value),
        ];

        return Inertia::render('secretary/dashboard', [
            'activeDate' => $activeDate,
            'leadership_service' => $leadershipServiceProp,
            'leadershipServiceAvailability' => $leadershipServiceProp,
            'meetings' => $meetings,
            'actionRequired' => $actionRequired,
            'latest' => $latest,
            'recentActivities' => $recentActivities,
            'metrics' => $stats['metrics'],
            'meetingMetrics' => $stats['meetingMetrics'],
            'statusDistribution' => $stats['statusDistribution'],
            'trendData' => $stats['trendData'],
            'period' => $period,
            'layout_variant' => 'secretary',
        ]);
    }

    public function statistics(Request $request): Response
    {
        $this->authorize('viewAny', LeadershipCorrespondence::class);

        $validated = $request->validate([
            'period' => ['nullable', 'string', 'in:all,this_month,30_days,7_days,today'],
        ]);

        $period = $validated['period'] ?? 'all';
        $now = Carbon::now('Asia/Jakarta');

        $stats = $this->calculateStatistics($period, $now);

        return Inertia::render('secretary/statistics', [
            'metrics' => $stats['metrics'],
            'meetingMetrics' => $stats['meetingMetrics'],
            'statusDistribution' => $stats['statusDistribution'],
            'trendData' => $stats['trendData'],
            'period' => $period,
            'canExport' => $request->user()->can('export', LeadershipCorrespondence::class),
            'layout_variant' => 'secretary',
        ]);
    }

    /**
     * @return array{
     *     metrics: array<string, int>,
     *     meetingMetrics: array<string, int>,
     *     statusDistribution: array<int, array{status: string, count: int, percentage: float}>,
     *     trendData: array<int, array{date: string, label: string, count: int}>
     * }
     */
    private function calculateStatistics(string $period, Carbon $now): array
    {
        $baseQuery = LeadershipCorrespondence::query();
        if ($period === 'today') {
            $baseQuery->whereBetween('submitted_at', [
                $now->clone()->startOfDay()->utc(),
                $now->clone()->endOfDay()->utc(),
            ]);
        } elseif ($period === '7_days') {
            $baseQuery->whereBetween('submitted_at', [
                $now->clone()->subDays(6)->startOfDay()->utc(),
                $now->clone()->endOfDay()->utc(),
            ]);
        } elseif ($period === '30_days') {
            $baseQuery->whereBetween('submitted_at', [
                $now->clone()->subDays(29)->startOfDay()->utc(),
                $now->clone()->endOfDay()->utc(),
            ]);
        } elseif ($period === 'this_month') {
            $baseQuery->whereBetween('submitted_at', [
                $now->clone()->startOfMonth()->utc(),
                $now->clone()->endOfDay()->utc(),
            ]);
        }

        $allInPeriod = (clone $baseQuery)->with(['appointment', 'visit'])->get(['id', 'status', 'submitted_at', 'appointment_id', 'visit_id']);

        $total = $allInPeriod->count();

        $pendingReview = $allInPeriod->filter(function ($c): bool {
            if ($c->appointment !== null && in_array($c->appointment->status, [
                AppointmentStatus::APPROVED->value,
                AppointmentStatus::IN_PROGRESS->value,
                AppointmentStatus::COMPLETED->value,
                AppointmentStatus::REJECTED->value,
                AppointmentStatus::CANCELLED->value,
                AppointmentStatus::NO_SHOW->value,
            ], true)) {
                return false;
            }

            return in_array($c->status, [
                LeadershipCorrespondenceStatus::Submitted,
                LeadershipCorrespondenceStatus::UnderSecretaryReview,
                LeadershipCorrespondenceStatus::UnderReview,
            ]);
        })->count();

        $verified = $allInPeriod->filter(fn ($c): bool => $c->status === LeadershipCorrespondenceStatus::Verified
            || ($c->appointment !== null && in_array($c->appointment->status, [
                AppointmentStatus::APPROVED->value,
                AppointmentStatus::IN_PROGRESS->value,
            ], true))
        )->count();

        $waitingLeadership = $allInPeriod->filter(fn ($c) => in_array($c->status, [
            LeadershipCorrespondenceStatus::Approved,
            LeadershipCorrespondenceStatus::ForwardedToLeadership,
        ]))->count();

        $responded = $allInPeriod->where('status', LeadershipCorrespondenceStatus::Responded)->count();
        $needsRevision = $allInPeriod->where('status', LeadershipCorrespondenceStatus::NeedsRevision)->count();
        $rejected = $allInPeriod->filter(fn ($c): bool => $c->status === LeadershipCorrespondenceStatus::Rejected
            || $c->appointment?->status === AppointmentStatus::REJECTED->value
        )->count();
        $completed = $allInPeriod->filter(fn ($c): bool => $c->status === LeadershipCorrespondenceStatus::Completed
            || $c->appointment?->status === AppointmentStatus::COMPLETED->value
            || $c->visit?->visit_status === VisitStatus::COMPLETED->value
        )->count();

        $cancelledOrRejectedFilter = fn ($c): bool => in_array($c->status, [
            LeadershipCorrespondenceStatus::Rejected,
            LeadershipCorrespondenceStatus::Cancelled,
        ]) || ($c->appointment && in_array($c->appointment->status, [
            AppointmentStatus::CANCELLED->value,
            AppointmentStatus::REJECTED->value,
            AppointmentStatus::NO_SHOW->value,
        ]));

        $realizedFilter = fn ($c): bool => ! $cancelledOrRejectedFilter($c) && (
            $c->appointment?->completed_at !== null
            || $c->appointment?->status === AppointmentStatus::COMPLETED->value
            || $c->visit?->completed_at !== null
            || $c->visit?->visit_status === VisitStatus::COMPLETED->value
        );

        $scheduledFilter = fn ($c): bool => ! $cancelledOrRejectedFilter($c)
            && ! $realizedFilter($c)
            && $c->appointment?->scheduled_at !== null;

        $acceptedFilter = fn ($c): bool => ! $cancelledOrRejectedFilter($c) && (
            in_array($c->status, [
                LeadershipCorrespondenceStatus::Approved,
                LeadershipCorrespondenceStatus::ForwardedToLeadership,
                LeadershipCorrespondenceStatus::Responded,
                LeadershipCorrespondenceStatus::Completed,
            ])
            || ($c->appointment && in_array($c->appointment->status, [
                AppointmentStatus::APPROVED->value,
                AppointmentStatus::IN_PROGRESS->value,
                AppointmentStatus::COMPLETED->value,
            ]))
        );

        $meetingMetrics = [
            'accepted' => $allInPeriod->filter($acceptedFilter)->count(),
            'scheduled' => $allInPeriod->filter($scheduledFilter)->count(),
            'realized' => $allInPeriod->filter($realizedFilter)->count(),
            'cancelled_or_rejected' => $allInPeriod->filter($cancelledOrRejectedFilter)->count(),
            'correspondence_completed' => $completed,
        ];

        $statusDistribution = [];
        $statusCounts = $allInPeriod->groupBy(fn ($c) => $c->status->value);
        foreach (LeadershipCorrespondenceStatus::cases() as $case) {
            $count = $statusCounts->has($case->value) ? $statusCounts->get($case->value)->count() : 0;
            if ($count > 0 || $total === 0) {
                $statusDistribution[] = [
                    'status' => $case->value,
                    'count' => $count,
                    'percentage' => $total > 0 ? round(($count / $total) * 100, 1) : 0,
                ];
            }
        }

        $trendDays = 7;
        if ($period === '30_days' || $period === 'this_month') {
            $trendDays = 14;
        }

        $trendData = [];
        for ($i = $trendDays - 1; $i >= 0; $i--) {
            $date = $now->clone()->subDays($i)->toDateString();
            $countOnDate = $allInPeriod->filter(fn ($c) => $c->submitted_at?->timezone('Asia/Jakarta')->toDateString() === $date)->count();
            $trendData[] = [
                'date' => $date,
                'label' => Carbon::parse($date)->locale('id')->isoFormat('D MMM'),
                'count' => $countOnDate,
            ];
        }

        return [
            'metrics' => [
                'total' => $total,
                'pending_review' => $pendingReview,
                'verified' => $verified,
                'waiting_leadership' => $waitingLeadership,
                'responded' => $responded,
                'needs_revision' => $needsRevision,
                'rejected' => $rejected,
                'completed' => $completed,
            ],
            'meetingMetrics' => $meetingMetrics,
            'statusDistribution' => $statusDistribution,
            'trendData' => $trendData,
        ];
    }
}
