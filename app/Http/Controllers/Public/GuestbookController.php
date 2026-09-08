<?php

namespace App\Http\Controllers\Public;

use App\Enums\IdentificationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\StorePublicGuestbookRequest;
use App\Models\Service;
use App\Models\ServiceHour;
use App\Services\NotificationService;
use App\Services\PublicGuestbookService;
use App\Services\StaffAttendanceService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class GuestbookController extends Controller
{
    public function __construct(
        protected PublicGuestbookService $guestbookService,
        protected NotificationService $notificationService,
        protected StaffAttendanceService $staffAttendanceService,
    ) {}

    /**
     * Display the public walk-in guestbook form.
     */
    public function create(): Response
    {
        $nowWib = now()->setTimezone('Asia/Jakarta');
        $check = ServiceHour::checkIsOpen($nowWib);
        $schedules = ServiceHour::ordered()->get();
        $scheduleSummary = ServiceHour::getActiveScheduleSummary();

        return Inertia::render('public/guestbook', [
            'services' => Service::active()
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'staff' => $this->staffAttendanceService->getAvailableStaff($nowWib),
            'identificationTypes' => IdentificationType::values(),
            'isClosed' => ! $check['is_open'],
            'closedReason' => $check['reason'],
            'closedMessage' => $check['message'],
            'schedules' => $schedules,
            'scheduleSummary' => $scheduleSummary,
            'currentServiceCloseTime' => $check['current_schedule']?->is_active
                ? substr($check['current_schedule']->close_time, 0, 5)
                : null,
            'serverTime' => $nowWib->format('H:i:s'),
        ]);
    }

    /**
     * Store a new public walk-in registration.
     */
    public function store(StorePublicGuestbookRequest $request): RedirectResponse
    {
        try {
            $visit = $this->guestbookService->registerWalkIn(
                $request->validated(),
                $request->file('surat_tugas'),
            );

            $this->notificationService->notifyNewWalkInVisit($visit);
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        abort_if($visit->queue_number === null || $visit->queue_date === null, 500, 'Nomor antrean kunjungan tidak tersedia.');

        $visit->loadMissing(['service:id,name', 'staff:id,name']);

        return redirect()->route('guestbook.create')->with([
            'success' => 'Kunjungan berhasil dicatat.',
            'guestbookVisit' => [
                'queue_number' => $visit->queue_number,
                'queue_type' => $visit->queue_type,
                'queue_date' => $visit->queue_date->toDateString(),
                'service_name' => $visit->service->name,
                'staff_name' => $visit->staff?->name,
            ],
        ]);
    }
}
