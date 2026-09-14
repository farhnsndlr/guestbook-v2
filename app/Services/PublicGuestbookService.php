<?php

namespace App\Services;

use App\Enums\VisitSource;
use App\Enums\VisitStatus;
use App\Models\ServiceHour;
use App\Models\Staff;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitLog;
use App\Models\Visitor;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class PublicGuestbookService
{
    public function __construct(
        protected AssignmentLetterService $letterService,
        protected StaffAttendanceService $staffAttendanceService,
        protected VisitQueueService $visitQueueService,
        protected VisitorIdentityService $visitorIdentityService,
    ) {}

    /**
     * Process public walk-in guestbook registration.
     *
     * @param array{
     *     nama_lengkap: string,
     *     jenis_kelamin: string,
     *     alamat: string,
     *     jenis_identitas: string,
     *     nomor_identitas: string,
     *     telepon: string,
     *     email: string,
     *     instansi: string,
     *     jabatan: string,
     *     layanan_id: string,
     *     pegawai_id?: string|null,
     *     catatan?: string|null,
     * } $data
     *
     * @throws \InvalidArgumentException
     */
    public function registerWalkIn(array $data, ?UploadedFile $letter = null, ?DateTimeInterface $currentTime = null, ?User $user = null): Visit
    {
        // Enforce dynamic walk-in schedule from database configuration
        $check = ServiceHour::checkIsOpen($currentTime);
        if (! $check['is_open']) {
            throw new \InvalidArgumentException($check['reason'] ?? 'Layanan kunjungan langsung saat ini tidak tersedia.');
        }

        if (! empty($data['pegawai_id'])) {
            $staff = Staff::find($data['pegawai_id']);

            if (! $staff || ! $this->staffAttendanceService->isAvailableForService($staff, $data['layanan_id'], $currentTime ?? now())) {
                throw new \InvalidArgumentException('Pegawai yang dipilih saat ini tidak tersedia. Silakan pilih pegawai lain atau lanjutkan konsultasi melalui Front Office.');
            }
        }

        return DB::transaction(function () use ($data, $letter, $currentTime, $user) {
            $email = $this->visitorIdentityService->normalizeEmail($data['email']);
            $visitor = $user?->hasVerifiedEmail() ? $user->visitor : null;

            if ($visitor === null && $user !== null) {
                throw new \InvalidArgumentException('Verifikasi email dan lengkapi profil sebelum mencatat kunjungan melalui akun.');
            }

            $visitor ??= Visitor::query()
                ->whereNull('user_id')
                ->where('identification_number', trim($data['nomor_identitas']))
                ->lockForUpdate()
                ->first();

            if (! $visitor) {
                $visitor = Visitor::create([
                    'name' => trim($data['nama_lengkap']),
                    'gender' => $data['jenis_kelamin'],
                    'phone' => trim($data['telepon']),
                    'email' => $email,
                    'address' => trim($data['alamat']),
                    'identification_type' => $data['jenis_identitas'],
                    'identification_number' => trim($data['nomor_identitas']),
                    'is_active' => true,
                ]);
            } elseif ($user === null) {
                $visitor->update([
                    'name' => trim($data['nama_lengkap']),
                    'gender' => $data['jenis_kelamin'],
                    'phone' => trim($data['telepon']),
                    'email' => $email,
                    'address' => trim($data['alamat']),
                    'identification_type' => $data['jenis_identitas'],
                ]);
            }

            // Create walk-in visit
            $visit = $this->visitQueueService->create([
                'visitor_id' => $visitor->id,
                'appointment_id' => null,
                'staff_id' => $data['pegawai_id'] ?? null,
                'service_id' => $data['layanan_id'],
                'visit_source' => VisitSource::WALK_IN->value,
                'visit_status' => VisitStatus::CREATED->value,
                'institution_name' => trim($data['instansi']),
                'visitor_position' => trim($data['jabatan']),
                'notes' => isset($data['catatan']) ? trim($data['catatan']) : null,
            ], $currentTime);

            // Create initial visit log
            VisitLog::create([
                'visit_id' => $visit->id,
                'previous_status' => null,
                'new_status' => VisitStatus::CREATED->value,
                'remarks' => 'Kunjungan langsung didaftarkan melalui buku tamu publik.',
            ]);

            // Attach assignment letter if provided
            if ($letter) {
                $this->letterService->upload($visit, $letter);
            }

            return $visit;
        });
    }
}
