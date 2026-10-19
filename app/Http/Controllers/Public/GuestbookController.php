<?php

namespace App\Http\Controllers\Public;

use App\Enums\IdentificationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\StorePublicGuestbookRequest;
use App\Http\Requests\StoreInstitutionRequest;
use App\Models\ServiceHour;
use App\Services\InstitutionService;
use App\Services\NotificationService;
use App\Services\PublicGuestbookService;
use App\Services\ServiceAvailabilityService;
use App\Services\ServiceBreakService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GuestbookController extends Controller
{
    public function __construct(
        protected PublicGuestbookService $guestbookService,
        protected ServiceAvailabilityService $availability,
        protected NotificationService $notificationService,
        protected InstitutionService $institutionService,
        protected ?ServiceBreakService $breakService = null,
    ) {
        $this->breakService ??= app(ServiceBreakService::class);
    }

    /**
     * Display the public walk-in guestbook form.
     */
    public function create(): Response
    {
        $nowWib = $this->breakService->currentDateTime();
        $check = ServiceHour::checkIsOpen($nowWib);
        $isBreak = $this->breakService->isBreakTime($nowWib);

        return Inertia::render('public/guestbook', [
            'services' => $this->availability->getAvailableServices($nowWib)->map->only(['id', 'code', 'name'])->values(),
            'identificationTypes' => IdentificationType::values(),
            'institutions' => $this->institutionService->search(null, 50)->map(fn ($i) => ['id' => $i->id, 'name' => $i->name])->values(),
            'isClosed' => ! $check['is_open'],
            'closedReason' => $check['reason'],
            'closedMessage' => $check['message'],
            'currentServiceSchedule' => $check['current_schedule'] ? [
                'is_active' => $check['current_schedule']->is_active,
                'open_time' => substr($check['current_schedule']->open_time, 0, 5),
                'close_time' => substr($check['current_schedule']->close_time, 0, 5),
            ] : null,
            'serverTime' => $nowWib->format('H:i:s'),
            'isBreak' => $isBreak,
            'breakMessage' => 'Layanan sedang istirahat pada pukul 12.00–13.00 WIB. Form dapat digunakan kembali setelah pukul 13.00 WIB.',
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
                user: $request->user()?->hasVerifiedEmail() === true && $request->user()?->hasRole('Registered Visitor')
                    ? $request->user()
                    : null,
            );

            if ($visit->wasRecentlyCreated) {
                $this->notificationService->notifyNewWalkInVisit($visit);
            }
        } catch (\InvalidArgumentException|\OverflowException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        $visit->loadMissing('service:id,name');

        return redirect()->route('guestbook.create')->with([
            'success' => 'Kunjungan langsung berhasil dicatat.',
            'guestbookVisit' => [
                'registration_reference' => $visit->id,
                'registration_status' => $visit->ticket_number === null ? 'waiting_pic' : 'ticket_issued',
                'queue_number' => $visit->queue_number,
                'queue_type' => $visit->queue_type,
                'queue_date' => $visit->queue_date?->toDateString(),
                'service_name' => $visit->service->name,
                'ticket_number' => $visit->ticket_number,
            ],
        ]);
    }

    /**
     * Search institutions for guestbook combobox.
     */
    public function institutions(Request $request): JsonResponse
    {
        $query = $request->query('q') ?? $request->query('search');
        $institutions = $this->institutionService->search($query, 30);

        return response()->json(
            $institutions->map(fn ($i) => [
                'id' => $i->id,
                'name' => $i->name,
            ])
        );
    }

    /**
     * Store a new institution from guestbook dialog.
     */
    public function storeInstitution(StoreInstitutionRequest $request): JsonResponse
    {
        $result = $this->institutionService->createOrFind($request->validated('name'));

        return response()->json([
            'id' => $result['institution']->id,
            'name' => $result['institution']->name,
            'was_created' => $result['was_created'],
            'suggestion' => $result['suggestion'] ? [
                'id' => $result['suggestion']->id,
                'name' => $result['suggestion']->name,
            ] : null,
        ], $result['was_created'] ? 201 : 200);
    }
}
