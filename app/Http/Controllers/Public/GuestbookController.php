<?php

namespace App\Http\Controllers\Public;

use App\Enums\IdentificationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\StorePublicGuestbookRequest;
use App\Models\Service;
use App\Models\Staff;
use App\Services\PublicGuestbookService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class GuestbookController extends Controller
{
    public function __construct(
        protected PublicGuestbookService $guestbookService,
    ) {}

    /**
     * Display the public walk-in guestbook form.
     */
    public function create(): Response
    {
        $nowWib = now()->setTimezone('Asia/Jakarta');
        $dayOfWeek = (int) $nowWib->isoFormat('E');
        $isClosedDay = $dayOfWeek < 1 || $dayOfWeek > 4;
        $isClosedTime = $nowWib->format('H:i:s') > '16:00:00';
        $isClosed = $isClosedDay || $isClosedTime;

        $closedReason = null;
        $closedMessage = null;
        if ($isClosedDay) {
            $closedReason = 'Maaf, layanan kunjungan langsung saat ini tidak tersedia.';
            $closedMessage = 'Jika Anda ingin mengatur kunjungan di luar jam layanan, Anda dapat mengajukan janji temu.';
        } elseif ($isClosedTime) {
            $closedReason = 'Maaf, layanan kunjungan langsung untuk hari ini sudah ditutup.';
            $closedMessage = 'Jika Anda tetap ingin melakukan kunjungan, Anda dapat mengajukan janji temu.';
        }

        return Inertia::render('public/guestbook', [
            'services' => Service::active()
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'staff' => Staff::active()
                ->with(['services:id,code,name'])
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'identificationTypes' => IdentificationType::values(),
            'isClosed' => $isClosed,
            'closedReason' => $closedReason,
            'closedMessage' => $closedMessage,
            'serverTime' => $nowWib->format('H:i:s'),
        ]);
    }

    /**
     * Store a new public walk-in registration.
     */
    public function store(StorePublicGuestbookRequest $request): RedirectResponse
    {
        try {
            $this->guestbookService->registerWalkIn(
                $request->validated(),
                $request->file('surat_tugas'),
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('guestbook.create')->with('success', 'Buku tamu berhasil diisi. Silakan menuju meja resepsionis untuk verifikasi.');
    }
}
