<?php

namespace App\Services;

use App\Enums\VisitSource;
use App\Enums\VisitStatus;
use App\Mail\VisitOwnershipConfirmationMail;
use App\Models\Service;
use App\Models\ServiceHour;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitLog;
use App\Models\Visitor;
use App\Models\VisitOwnershipConfirmation;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PublicGuestbookService
{
    public function __construct(
        protected AssignmentLetterService $letterService,
        protected ServiceAvailabilityService $availability,
        protected VisitQueueService $visitQueueService,
        protected VisitorIdentityService $visitorIdentityService,
        protected ?ServiceBreakService $breakService = null,
    ) {
        $this->breakService ??= app(ServiceBreakService::class);
    }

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

        $now = $this->breakService->parseDateTime($currentTime);
        $this->breakService->assertNotBreakTime($now);

        $token = null;
        $registrationKey = $data['registration_key'] ?? null;
        if ($registrationKey === null) {
            throw ValidationException::withMessages(['registration_key' => 'Referensi pengiriman wajib diisi.']);
        }
        $fingerprintData = $data;
        unset($fingerprintData['registration_key'], $fingerprintData['surat_tugas']);
        ksort($fingerprintData);
        $fingerprint = hash('sha256', json_encode($fingerprintData, JSON_THROW_ON_ERROR).($letter ? hash_file('sha256', $letter->getRealPath()) : '').'|'.($user?->id ?? 'guest'));
        $visit = DB::transaction(function () use ($data, $letter, $currentTime, $user, &$token, $registrationKey, $fingerprint) {
            $key = hash('sha256', $registrationKey);
            DB::table('registration_submission_locks')->insertOrIgnore(['key' => $key]);
            DB::table('registration_submission_locks')->where('key', $key)->lockForUpdate()->first();
            $existing = Visit::withTrashed()->where('registration_key', $key)->first();
            if ($existing !== null) {
                if (! hash_equals($existing->registration_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['registration_key' => 'Referensi pengiriman sudah dipakai untuk data berbeda.']);
                }

                return $existing;
            }
            $service = Service::query()->findOrFail($data['layanan_id']);
            $this->availability->lockTeams($service->teams()->pluck('teams.id')->all());
            if (! $this->availability->getAvailableServices($currentTime)->contains('id', $service->id)) {
                throw new \InvalidArgumentException('Layanan kunjungan langsung saat ini tidak tersedia.');
            }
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
                    'institution_name' => trim($data['instansi']),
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
                    'institution_name' => trim($data['instansi']),
                ]);
            }

            app(InstitutionService::class)->createOrFind($data['instansi']);

            // Create walk-in visit
            $visit = $this->visitQueueService->create([
                'visitor_id' => $visitor->id,
                'registration_key' => $key,
                'registration_fingerprint' => $fingerprint,
                'appointment_id' => null,
                'staff_id' => null,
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

            if ($user === null && $email !== null) {
                $token = Str::random(64);
                VisitOwnershipConfirmation::create([
                    'visit_id' => $visit->id,
                    'email' => $email,
                    'token_hash' => hash('sha256', $token),
                    'expires_at' => now()->addHours(24),
                ]);
            }

            return $visit;
        }, 3);

        if ($token !== null) {
            Mail::to($visit->visitor->email)->send(new VisitOwnershipConfirmationMail(
                $visit,
                route('visit-ownership-confirmations.show', $token),
            ));
        }

        return $visit;
    }
}
