<?php

namespace App\Http\Controllers\Public;

use App\Enums\IdentificationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\StorePublicGuestbookRequest;
use App\Models\Service;
use App\Models\ServiceHour;
use App\Models\Staff;
use App\Services\NotificationService;
use App\Services\PublicGuestbookService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class GuestbookController extends Controller
{
    public function __construct(
        protected PublicGuestbookService $guestbookService,
        protected NotificationService $notificationService,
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
            'staff' => Staff::active()
                ->with(['services:id,code,name'])
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'identificationTypes' => IdentificationType::values(),
            'isClosed' => ! $check['is_open'],
            'closedReason' => $check['reason'],
            'closedMessage' => $check['message'],
            'schedules' => $schedules,
            'scheduleSummary' => $scheduleSummary,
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

        return redirect()->route('guestbook.create')->with('success', 'Buku tamu berhasil diisi. Silakan menuju meja resepsionis untuk verifikasi.');
    }
}
