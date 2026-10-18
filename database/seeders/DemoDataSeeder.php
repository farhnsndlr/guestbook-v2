<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Enums\RoleName;
use App\Enums\StaffAttendanceStatus;
use App\Enums\VisitStatus;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\Position;
use App\Models\Service;
use App\Models\ServiceHour;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Services\StaffAssignmentService;
use App\Services\TeamManagementService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DemoDataSeeder extends Seeder
{
    private const PASSWORD = 'Password123!';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DemoDataSeeder hanya boleh dijalankan pada environment local atau testing.');
        }

        $this->call([RoleSeeder::class, PermissionSeeder::class, RolePermissionSeeder::class]);

        DB::transaction(function (): void {
            $positions = $this->seedPositions();
            $services = $this->seedServices();
            $frontOffice = $this->seedFrontOffice();
            $staff = $this->seedStaff($positions, $services);
            $visitors = $this->seedVisitors();
            $this->seedServiceHours();
            $appointments = $this->seedAppointments($visitors, $services, $staff);
            $visits = $this->seedVisits($visitors, $services, $staff, $appointments);
            $this->seedFeedback($visits, $appointments);
            $this->seedAttendances($staff, $frontOffice);
        });
    }

    /** @return list<Position> */
    private function seedPositions(): array
    {
        $names = [
            'Direktur Sumber Daya', 'Kepala Bagian Tata Usaha', 'Koordinator Layanan',
            'Ketua Tim Kerja', 'Analis SDM', 'Pengelola Kepegawaian',
            'Pranata Komputer', 'Administrator Layanan', 'Verifikator',
            'Staf Pelayanan', 'Analis Kebijakan Ahli Madya',
            'Koordinator Administrasi dan Transformasi Digital',
        ];

        return array_map(fn (string $name): Position => Position::firstOrCreate(['name' => $name]), $names);
    }

    /** @return list<Service> */
    private function seedServices(): array
    {
        $names = [
            'Konsultasi Pengembangan Karier dan Kompetensi Sumber Daya Manusia',
            'Verifikasi Dokumen Kepegawaian', 'Layanan Informasi Beasiswa',
            'Konsultasi Jabatan Fungsional', 'Validasi Data Pendidik dan Tenaga Kependidikan',
            'Fasilitasi Pengembangan Kompetensi', 'Layanan Administrasi Mutasi',
            'Konsultasi Regulasi Sumber Daya', 'Permohonan Informasi Publik',
            'Layanan Pengaduan dan Tindak Lanjut', 'Arsip dan Legalisasi Dokumen',
        ];

        $services = [];
        foreach ($names as $index => $name) {
            $services[] = Service::updateOrCreate(
                ['code' => sprintf('DEMO-SVC-%02d', $index + 1)],
                [
                    'name' => $name,
                    'description' => "DEMO — Layanan simulasi {$name} untuk pengujian tampilan dan proses bisnis.",
                    'is_active' => $index !== 10,
                ],
            );
        }

        return $services;
    }

    /** @return list<User> */
    private function seedFrontOffice(): array
    {
        $users = [];
        for ($index = 1; $index <= 4; $index++) {
            $user = User::updateOrCreate(
                ['email' => "demo.fo{$index}@guestbook.test"],
                [
                    'name' => "DEMO Front Office {$index}",
                    'password' => Hash::make(self::PASSWORD),
                    'email_verified_at' => now(),
                ],
            );
            $user->syncRoles(RoleName::FRONT_OFFICE->value);
            $users[] = $user;
        }

        return $users;
    }

    /**
     * @param  list<Position>  $positions
     * @param  list<Service>  $services
     * @return list<Staff>
     */
    private function seedStaff(array $positions, array $services): array
    {
        $staffRecords = [];
        $activeServices = array_slice($services, 0, 10);
        $team = Team::firstOrCreate(['code' => 'DEMO-TEAM'], ['name' => 'Tim Layanan Demo', 'is_active' => true]);
        foreach ($activeServices as $service) {
            app(TeamManagementService::class)->mapService($team, $service);
        }

        for ($index = 1; $index <= 42; $index++) {
            $email = sprintf('demo.pegawai%02d@guestbook.test', $index);
            $name = $index === 42
                ? 'DEMO Pegawai dengan Nama Sangat Panjang untuk Pengujian Pembungkusan Teks Antarmuka'
                : sprintf('DEMO Pegawai %02d', $index);
            $user = User::updateOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => Hash::make(self::PASSWORD), 'email_verified_at' => now()],
            );
            $user->syncRoles(RoleName::STAFF->value);

            $staff = Staff::updateOrCreate(
                ['email' => $email],
                [
                    'user_id' => $user->id,
                    'position_id' => $positions[($index - 1) % count($positions)]->id,
                    'name' => $name,
                    'phone' => sprintf('0812900%05d', $index),
                    'is_active' => $index <= 36,
                ],
            );

            if ($staff->is_active) {
                $serviceIndexes = [$index % 10];
                if ($index % 3 === 0) {
                    $serviceIndexes[] = ($index + 1) % 10;
                }
                if ($index % 7 === 0) {
                    $serviceIndexes[] = ($index + 2) % 10;
                }
                if ($index <= 7) {
                    $serviceIndexes[] = 0;
                }
                if ($index >= 8 && $index <= 14) {
                    $serviceIndexes[] = 1;
                }

                app(TeamManagementService::class)->addMember($team, $staff);
                app(StaffAssignmentService::class)->sync($staff, array_map(
                    fn (int $serviceIndex): string => $activeServices[$serviceIndex]->id,
                    array_unique($serviceIndexes),
                ));
            }

            $staffRecords[] = $staff;
        }

        foreach ($activeServices as $index => $service) {
            if (! $service->staff()->where('staff.is_active', true)->exists()) {
                app(StaffAssignmentService::class)->assign($staffRecords[$index], $service->id);
            }
        }

        return $staffRecords;
    }

    /** @return list<Visitor> */
    private function seedVisitors(): array
    {
        $institutions = [
            'Universitas Nusantara Contoh', 'Institut Teknologi Demo', 'Politeknik Negeri Simulasi',
            'Yayasan Pendidikan Cakrawala', 'Pusat Studi Kebijakan dan Transformasi Pendidikan Indonesia',
            'Sekolah Tinggi Ilmu Administrasi Contoh', null,
        ];
        $visitors = [];

        for ($index = 1; $index <= 200; $index++) {
            $email = sprintf('demo.pengunjung%03d@example.test', $index);
            $name = $index === 200
                ? 'DEMO Pengunjung dengan Nama Sangat Panjang untuk Pengujian Tampilan Kartu dan Tabel Responsif'
                : sprintf('DEMO Pengunjung %03d', $index);
            $user = null;

            if ($index <= 50) {
                $user = User::updateOrCreate(
                    ['email' => $email],
                    ['name' => $name, 'password' => Hash::make(self::PASSWORD), 'email_verified_at' => now()],
                );
                $user->syncRoles(RoleName::REGISTERED_VISITOR->value);
            }

            $visitors[] = Visitor::updateOrCreate(
                ['email' => $email],
                [
                    'user_id' => $user?->id,
                    'name' => $name,
                    'gender' => $index % 2 === 0 ? 'L' : 'P',
                    'phone' => sprintf('082180%06d', $index),
                    'address' => "Jalan DEMO Nomor {$index}, Kecamatan Simulasi, Kota Contoh, Indonesia",
                    'institution_name' => $institutions[$index % count($institutions)],
                    'identification_type' => $index % 2 === 0 ? 'NIK' : 'NUPTK',
                    'identification_number' => sprintf('9901%012d', $index),
                    'is_active' => $index <= 180,
                ],
            );
        }

        return $visitors;
    }

    private function seedServiceHours(): void
    {
        $dayNames = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        foreach ($dayNames as $day => $name) {
            ServiceHour::updateOrCreate(
                ['day_of_week' => $day],
                [
                    'day_name' => $name,
                    'is_active' => $day <= 5,
                    'open_time' => '08:00:00',
                    'close_time' => $day === 5 ? '16:30:00' : '16:00:00',
                    'notes' => $day > 5 ? 'Tutup' : ($day === 5 ? 'DEMO jadwal Jumat' : null),
                ],
            );
        }
    }

    /**
     * @param  list<Visitor>  $visitors
     * @param  list<Service>  $services
     * @param  list<Staff>  $staff
     * @return list<Appointment>
     */
    private function seedAppointments(array $visitors, array $services, array $staff): array
    {
        $statuses = [
            AppointmentStatus::COMPLETED->value, AppointmentStatus::COMPLETED->value,
            AppointmentStatus::COMPLETED->value, AppointmentStatus::PENDING->value,
            AppointmentStatus::PENDING->value, AppointmentStatus::APPROVED->value,
            AppointmentStatus::APPROVED->value, AppointmentStatus::REJECTED->value,
            AppointmentStatus::CANCELLED->value, AppointmentStatus::RESCHEDULED->value,
            AppointmentStatus::NO_SHOW->value, AppointmentStatus::IN_PROGRESS->value,
        ];
        $appointments = [];

        for ($index = 1; $index <= 360; $index++) {
            $service = $services[$this->weightedServiceIndex($index)];
            $assignedStaff = $this->staffForService($service, $staff, $index);
            $scheduledAt = $this->demoDate($index, 360)->setTime(8 + ($index % 8), ($index % 4) * 15);
            $status = $statuses[$index % count($statuses)];
            $isCompleted = $status === AppointmentStatus::COMPLETED->value;
            $hasResult = $isCompleted && $index % 5 !== 0;

            $appointments[] = Appointment::updateOrCreate(
                ['feedback_token' => hash('sha256', "DEMO-APPOINTMENT-{$index}")],
                [
                    'visitor_id' => $visitors[$index % count($visitors)]->id,
                    'staff_id' => $assignedStaff->id,
                    'service_id' => $service->id,
                    'scheduled_at' => $scheduledAt,
                    'started_at' => $isCompleted ? $scheduledAt->addMinutes(5) : null,
                    'completed_at' => $isCompleted ? $scheduledAt->addMinutes(50) : null,
                    'purpose' => "DEMO konsultasi layanan nomor {$index}",
                    'description' => 'Data simulasi untuk pengujian alur janji temu dan tampilan riwayat.',
                    'status' => $status,
                    'rejection_reason' => $status === AppointmentStatus::REJECTED->value ? 'DEMO jadwal atau dokumen belum memenuhi ketentuan.' : null,
                    'original_scheduled_at' => $status === AppointmentStatus::RESCHEDULED->value ? $scheduledAt->subDay() : null,
                    'rescheduled_to' => $status === AppointmentStatus::RESCHEDULED->value ? $scheduledAt : null,
                    'meeting_result' => $hasResult ? $this->resultText($index) : null,
                    'follow_up' => $hasResult && $index % 2 === 0 ? 'Tindak lanjut dikirim melalui email demo.' : null,
                    'follow_up_status' => $hasResult && $index % 2 === 0 ? ($index % 4 === 0 ? 'Completed' : 'Pending') : null,
                    'result_recorded_at' => $hasResult ? $scheduledAt->addMinutes(50) : null,
                    'result_recorded_by' => $hasResult ? $assignedStaff->user_id : null,
                    'created_at' => $scheduledAt->subDays(7),
                    'updated_at' => $scheduledAt,
                ],
            );
        }

        return $appointments;
    }

    /**
     * @param  list<Visitor>  $visitors
     * @param  list<Service>  $services
     * @param  list<Staff>  $staff
     * @param  list<Appointment>  $appointments
     * @return list<Visit>
     */
    private function seedVisits(array $visitors, array $services, array $staff, array $appointments): array
    {
        $statuses = [
            VisitStatus::COMPLETED->value, VisitStatus::COMPLETED->value,
            VisitStatus::COMPLETED->value, VisitStatus::CREATED->value,
            VisitStatus::VERIFIED->value, VisitStatus::CHECKED_IN->value,
            VisitStatus::WAITING->value, VisitStatus::IN_SERVICE->value,
            VisitStatus::WAITING->value, VisitStatus::COMPLETED->value,
        ];
        $visits = [];

        for ($index = 1; $index <= 420; $index++) {
            $service = $services[$this->weightedServiceIndex($index + 3)];
            $assignedStaff = $this->staffForService($service, $staff, $index);
            $arrivedAt = $index <= 18
                ? CarbonImmutable::now('Asia/Jakarta')->startOfDay()->addHours(8)->addMinutes($index * 7)
                : $this->demoDate($index, 420)->setTime(8 + ($index % 8), ($index % 6) * 10);
            $status = $index <= 18 ? $statuses[$index % 5] : $statuses[$index % count($statuses)];
            $isStarted = in_array($status, [VisitStatus::IN_SERVICE->value, VisitStatus::COMPLETED->value], true);
            $isCompleted = $status === VisitStatus::COMPLETED->value;
            $hasResult = $isCompleted && $index % 5 !== 0;

            $visits[] = Visit::updateOrCreate(
                ['feedback_token' => hash('sha256', "DEMO-VISIT-{$index}")],
                [
                    'visitor_id' => $visitors[$index % count($visitors)]->id,
                    'appointment_id' => $index % 9 === 0 ? $appointments[$index % count($appointments)]->id : null,
                    'staff_id' => $assignedStaff->id,
                    'service_id' => $service->id,
                    'visit_source' => $index % 9 === 0 ? 'Appointment' : 'Walk-in',
                    'visit_status' => $status,
                    'institution_name' => $visitors[$index % count($visitors)]->institution_name,
                    'visitor_position' => $index % 3 === 0 ? 'Koordinator Administrasi' : 'Staf',
                    'institution_type' => $index % 2 === 0 ? 'Perguruan Tinggi' : 'Mitra Pendidikan',
                    'notes' => "DEMO kunjungan langsung nomor {$index} untuk konsultasi dan verifikasi.",
                    'arrived_at' => $arrivedAt,
                    'started_at' => $isStarted ? $arrivedAt->addMinutes(12) : null,
                    'completed_at' => $isCompleted ? $arrivedAt->addMinutes(52) : null,
                    'meeting_result' => $hasResult ? $this->resultText($index) : null,
                    'follow_up' => $hasResult && $index % 2 === 0 ? 'Pengunjung diminta memantau email demo untuk informasi lanjutan.' : null,
                    'follow_up_status' => $hasResult && $index % 2 === 0 ? ($index % 4 === 0 ? 'Completed' : 'Pending') : null,
                    'result_recorded_at' => $hasResult ? $arrivedAt->addMinutes(52) : null,
                    'result_recorded_by' => $hasResult ? $assignedStaff->user_id : null,
                    'created_at' => $arrivedAt,
                    'updated_at' => $arrivedAt->addHour(),
                ],
            );
        }

        return $visits;
    }

    /** @param list<Visit> $visits @param list<Appointment> $appointments */
    private function seedFeedback(array $visits, array $appointments): void
    {
        $completedVisits = array_values(array_filter($visits, fn (Visit $visit): bool => $visit->visit_status === VisitStatus::COMPLETED->value));
        $completedAppointments = array_values(array_filter($appointments, fn (Appointment $appointment): bool => $appointment->status === AppointmentStatus::COMPLETED->value));
        $ratings = [5, 5, 5, 5, 4, 4, 4, 4, 3, 3, 2, 1];

        foreach (array_slice($completedVisits, 0, 100) as $index => $visit) {
            Feedback::updateOrCreate(
                ['visit_id' => $visit->id],
                [
                    'appointment_id' => null,
                    'rating' => $ratings[$index % count($ratings)],
                    'comment' => $this->feedbackText($index),
                    'submitted_at' => $visit->completed_at,
                ],
            );
        }

        foreach (array_slice($completedAppointments, 0, 90) as $index => $appointment) {
            Feedback::updateOrCreate(
                ['appointment_id' => $appointment->id],
                [
                    'visit_id' => null,
                    'rating' => $ratings[($index + 3) % count($ratings)],
                    'comment' => $this->feedbackText($index + 55),
                    'submitted_at' => $appointment->completed_at,
                ],
            );
        }
    }

    /** @param list<Staff> $staff @param list<User> $frontOffice */
    private function seedAttendances(array $staff, array $frontOffice): void
    {
        $start = CarbonImmutable::now('Asia/Jakarta')->subDays(89)->startOfDay();
        foreach ($staff as $staffIndex => $staffMember) {
            for ($offset = 0; $offset < 90; $offset++) {
                $date = $start->addDays($offset);
                if ($date->isWeekend() || ($date->isToday() && $staffIndex % 3 === 0)) {
                    continue;
                }

                $status = ($staffIndex + $offset) % 10 === 0
                    ? StaffAttendanceStatus::Absent
                    : StaffAttendanceStatus::Present;
                $recorder = $offset % 4 === 0 ? $frontOffice[$offset % count($frontOffice)] : $staffMember->user;

                $attendance = StaffAttendance::query()
                    ->where('staff_id', $staffMember->id)
                    ->whereDate('attendance_date', $date->toDateString())
                    ->first() ?? new StaffAttendance([
                        'staff_id' => $staffMember->id,
                        'attendance_date' => $date->toDateString(),
                    ]);

                $attendance->fill([
                    'status' => $status,
                    'recorded_by' => $recorder->id,
                    'recorded_at' => $date->setTime(7, 30 + (($staffIndex + $offset) % 30)),
                    'updated_by' => null,
                ])->save();
            }
        }
    }

    private function weightedServiceIndex(int $index): int
    {
        $distribution = [0, 0, 0, 1, 1, 1, 2, 2, 3, 4, 5, 6, 7, 8, 9];

        return $distribution[$index % count($distribution)];
    }

    /** @param list<Staff> $staff */
    private function staffForService(Service $service, array $staff, int $index): Staff
    {
        $assigned = $service->staff()->where('staff.is_active', true)->orderBy('staff.id')->get();

        return $assigned->isNotEmpty() ? $assigned[$index % $assigned->count()] : $staff[0];
    }

    private function demoDate(int $index, int $total): CarbonImmutable
    {
        if ($index <= (int) ($total * 0.45)) {
            return CarbonImmutable::create(2026, 8, 1, 0, 0, 0, 'Asia/Jakarta')->addDays($index % 61);
        }

        return CarbonImmutable::create(2026, 1, 1, 0, 0, 0, 'Asia/Jakarta')->addDays(($index * 17) % 365);
    }

    private function resultText(int $index): string
    {
        $results = [
            'Dokumen telah diverifikasi dan diteruskan.',
            'Pengunjung diminta melengkapi dokumen pendukung.',
            'Permohonan memerlukan koordinasi dengan unit terkait.',
            'Informasi layanan telah disampaikan.',
        ];

        return 'DEMO — '.$results[$index % count($results)];
    }

    private function feedbackText(int $index): string
    {
        $comments = [
            'DEMO — Pelayanan jelas, ramah, dan membantu proses administrasi.',
            'DEMO — Informasi mudah dipahami dan petugas memberikan arahan yang lengkap.',
            'DEMO — Waktu tunggu cukup baik, tetapi informasi tindak lanjut dapat diperjelas.',
            'DEMO — Komentar panjang untuk menguji pembungkusan teks pada kartu mobile dan tabel desktop. Petugas menjelaskan setiap tahap secara runtut serta memberikan informasi tindak lanjut yang dapat dipahami.',
        ];

        return $comments[$index % count($comments)];
    }
}
