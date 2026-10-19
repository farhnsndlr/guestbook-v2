<?php

namespace App\Exports;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ServiceMonitoringExport implements Export, WithMultipleSheets
{
    /**
     * @param  Collection<int, array<string, mixed>>  $services
     * @param  Collection<int, array<string, mixed>>  $activities
     * @param  array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string}  $filters
     * @param  array<string, mixed>  $summary
     */
    public function __construct(
        private Collection $services,
        private Collection $activities,
        private array $filters,
        private array $summary,
        private string $serviceName,
    ) {}

    /** @return array<int, ArraySheet> */
    public function sheets(): array
    {
        return [
            new ArraySheet('Ringkasan', $this->summaryRows(), 4),
            new ArraySheet('Aktivitas Layanan', $this->activityRows()),
            new ArraySheet('Rating Layanan', $this->ratingRows()),
            new ArraySheet('Detail Aktivitas', $this->detailRows()),
        ];
    }

    /** @return array<int, array<int, int|float|string|null>> */
    private function summaryRows(): array
    {
        return [
            ['RINGKASAN MONITORING LAYANAN'],
            ['Periode Monitoring', $this->period()],
            ['Layanan', $this->serviceName],
            ['Informasi', 'Nilai'],
            ['Tanggal Mulai', $this->date($this->filters['start_date'])],
            ['Tanggal Akhir', $this->date($this->filters['end_date'])],
            ['Total Aktivitas', $this->summary['total_activity']],
            ['Total Kunjungan Langsung', $this->summary['direct_visits']],
            ['Total Janji Temu', $this->summary['appointments']],
            ['Total Layanan Memiliki Aktivitas', $this->summary['active_services']],
            ['Total Feedback', $this->summary['feedback_count']],
            ['Rata-rata Rating', $this->summary['average_rating'] ?? '-'],
        ];
    }

    /** @return array<int, array<int, int|float|string|null>> */
    private function activityRows(): array
    {
        $rows = [['No.', 'Nama Layanan', 'Total Kunjungan Langsung', 'Total Janji Temu', 'Total Aktivitas', 'Tim', 'Registrasi', 'Tiket resmi', 'Menunggu PIC', 'Menunggu layanan', 'Sedang dilayani', 'Selesai', 'Batal']];

        foreach ($this->services->sortByDesc('total_activity')->values() as $index => $service) {
            $rows[] = [$index + 1, $service['name'], $service['direct_visits'], $service['appointments'], $service['total_activity'], implode(', ', $service['teams'] ?? []), $service['registrations'] ?? 0, $service['official_tickets'] ?? 0, $service['waiting_pic'] ?? 0, $service['waiting_service'] ?? 0, $service['in_service'] ?? 0, $service['finished'] ?? 0, $service['cancelled'] ?? 0];
        }

        return $rows;
    }

    /** @return array<int, array<int, int|float|string|null>> */
    private function ratingRows(): array
    {
        $rows = [['No.', 'Nama Layanan', 'Jumlah Feedback', 'Rata-rata Rating', 'Tim']];
        $services = $this->services->sortBy(fn (array $service): array => [$service['feedback_count'] === 0 ? 1 : 0, $service['rating_average'] ?? PHP_FLOAT_MAX, $service['name']])->values();

        foreach ($services as $index => $service) {
            $rows[] = [$index + 1, $service['name'], $service['feedback_count'], $service['rating_average'] ?? '-', implode(', ', $service['teams'] ?? [])];
        }

        return $rows;
    }

    /** @return array<int, array<int, int|float|string|null>> */
    private function detailRows(): array
    {
        $rows = [['Tanggal', 'Jenis Aktivitas', 'Layanan', 'Pengunjung', 'Pegawai', 'Keperluan', 'Status', 'Hasil Pertemuan', 'Tindak Lanjut', 'Status Tindak Lanjut', 'Dicatat Oleh', 'Waktu Pencatatan', 'Tim', 'Status Penugasan', 'Rating']];

        foreach ($this->activities as $activity) {
            $rows[] = [
                $this->date($activity['date']),
                $activity['type'] === 'visit' ? 'Kunjungan Langsung' : 'Janji Temu',
                $activity['service'],
                $activity['visitor'],
                $activity['staff'],
                $activity['purpose'] ?: 'Belum dicatat',
                $activity['status'],
                $activity['meeting_result'] ?: 'Belum dicatat',
                $activity['follow_up'] ?: 'Belum dicatat',
                $activity['follow_up_status'] ?: 'Belum dicatat',
                $activity['result_recorder'] ?: 'Belum dicatat',
                $activity['result_recorded_at'] ? $activity['result_recorded_at']->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' : 'Belum dicatat',
                $activity['team'],
                $activity['assignment_status'],
                $activity['rating'],
            ];
        }

        return $rows;
    }

    private function period(): string
    {
        return $this->filters['start_date'] === $this->filters['end_date']
            ? $this->date($this->filters['start_date'])
            : $this->date($this->filters['start_date']).' sampai '.$this->date($this->filters['end_date']);
    }

    private function date(string $date): string
    {
        return Carbon::parse($date)->locale('id')->translatedFormat('j F Y');
    }
}
