<?php

namespace App\Services;

use App\Enums\VisitSource;
use App\Enums\VisitStatus;
use App\Models\Staff;
use App\Models\Visit;
use App\Models\Visitor;
use App\Models\VisitLog;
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
     * @param UploadedFile|null $letter
     * @return Visit
     *
     * @throws \InvalidArgumentException
     */
    public function registerWalkIn(array $data, ?UploadedFile $letter = null): Visit
    {
        // Enforce walk-in schedule: Monday-Thursday only, cutoff after 16:00 (Asia/Jakarta / WIB)
        $nowWib = now()->setTimezone('Asia/Jakarta');

        // Day of week: 1 = Monday, 4 = Thursday, 5 = Friday, 6 = Saturday, 7 = Sunday
        $dayOfWeek = (int) $nowWib->isoFormat('E');
        if ($dayOfWeek < 1 || $dayOfWeek > 4) {
            throw new \InvalidArgumentException('Kunjungan langsung hanya dapat diajukan pada hari Senin sampai Kamis.');
        }

        // At exactly 16:00:00 is allowed; after 16:00 is not allowed
        if ($nowWib->format('H:i:s') > '16:00:00') {
            throw new \InvalidArgumentException('Kunjungan langsung hanya dapat diajukan sampai pukul 16.00 WIB.');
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
