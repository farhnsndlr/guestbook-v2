<?php

namespace App\Services;

use App\Enums\VisitSource;
use App\Enums\VisitStatus;
use App\Models\ServiceHour;
use App\Models\Staff;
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
     *     email?: string|null,
     *     instansi: string,
     *     jabatan: string,
     *     layanan_id: string,
     *     pegawai_id: string,
     *     catatan?: string|null,
     * } $data
     *
     * @throws \InvalidArgumentException
     */
    public function registerWalkIn(array $data, ?UploadedFile $letter = null, ?DateTimeInterface $currentTime = null): Visit
    {
        // Enforce dynamic walk-in schedule from database configuration
        $check = ServiceHour::checkIsOpen($currentTime);
        if (! $check['is_open']) {
            throw new \InvalidArgumentException($check['reason'] ?? 'Layanan kunjungan langsung saat ini tidak tersedia.');
        }

        // Validate staff handles the selected service
        $staff = Staff::with('services')->findOrFail($data['pegawai_id']);
        if (! $staff->is_active) {
            throw new \InvalidArgumentException('Pegawai yang dipilih tidak aktif.');
        }

        if (! $staff->services()->where('service_id', $data['layanan_id'])->exists()) {
            throw new \InvalidArgumentException('Pegawai tidak menangani layanan yang dipilih.');
        }

        return DB::transaction(function () use ($data, $letter) {
            // Find existing visitor by identification_number or create new
            $visitor = Visitor::where('identification_number', trim($data['nomor_identitas']))->first();

            if ($visitor) {
                $visitor->update([
                    'name' => trim($data['nama_lengkap']),
                    'gender' => $data['jenis_kelamin'],
                    'phone' => trim($data['telepon']),
                    'email' => isset($data['email']) ? trim($data['email']) : $visitor->email,
                    'address' => trim($data['alamat']),
                    'identification_type' => $data['jenis_identitas'],
                ]);
            } else {
                $visitor = Visitor::create([
                    'name' => trim($data['nama_lengkap']),
                    'gender' => $data['jenis_kelamin'],
                    'phone' => trim($data['telepon']),
                    'email' => isset($data['email']) ? trim($data['email']) : null,
                    'address' => trim($data['alamat']),
                    'identification_type' => $data['jenis_identitas'],
                    'identification_number' => trim($data['nomor_identitas']),
                    'is_active' => true,
                ]);
            }

            // Create walk-in visit
            $visit = Visit::create([
                'visitor_id' => $visitor->id,
                'appointment_id' => null,
                'staff_id' => $data['pegawai_id'],
                'service_id' => $data['layanan_id'],
                'visit_source' => VisitSource::WALK_IN->value,
                'visit_status' => VisitStatus::CREATED->value,
                'institution_name' => trim($data['instansi']),
                'visitor_position' => trim($data['jabatan']),
                'notes' => isset($data['catatan']) ? trim($data['catatan']) : null,
            ]);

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
