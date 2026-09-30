<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class HistoryExport implements Export, FromArray, ShouldAutoSize, WithEvents
{
    /** @param Collection<int, array<string, mixed>> $rows */
    public function __construct(private Collection $rows, private string $period, private bool $hideStaff = false) {}

    /** @return array<int, array<int, int|string>> */
    public function array(): array
    {
        $headers = ['No', 'Tanggal Jadwal', 'Waktu Jadwal', 'Waktu Mulai Aktual', 'Waktu Selesai', 'Durasi', 'Jenis Aktivitas', 'Nomor Referensi', 'Nama Pengunjung', 'Email', 'Nomor Telepon', 'Instansi', 'Layanan', 'Kode Layanan'];
        if (! $this->hideStaff) {
            $headers[] = 'Pegawai';
        }
        array_push($headers, 'Status', 'Keperluan', 'Hasil Pertemuan', 'Tindak Lanjut', 'Rating', 'Komentar Feedback');
        $data = [['RIWAYAT AKTIVITAS LAYANAN'], ['Periode', $this->period], ['Diekspor', now('Asia/Jakarta')->format('d/m/Y H:i').' WIB'], [], $headers];

        foreach ($this->rows as $index => $row) {
            $activityAt = now()->parse($row->activity_at)->setTimezone('Asia/Jakarta');
            $scheduledAt = $row->scheduled_at ? now()->parse($row->scheduled_at)->setTimezone('Asia/Jakarta') : null;
            $startedAt = $row->started_at ? now()->parse($row->started_at)->setTimezone('Asia/Jakarta') : null;
            $completedAt = $row->completed_at ? now()->parse($row->completed_at)->setTimezone('Asia/Jakarta') : null;
            $date = $scheduledAt ?? $activityAt;
            $duration = $startedAt && $completedAt
                ? $startedAt->diffInMinutes($completedAt).' menit'
                : ($startedAt ? 'Sedang berlangsung' : '-');
            $record = [
                $index + 1, $date->format('d/m/Y'), $scheduledAt?->format('H:i').' WIB' ?: '-', $startedAt?->format('H:i').' WIB' ?: '-', $completedAt?->format('H:i').' WIB' ?: '-', $duration,
                $row->type_label, $row->reference, $row->visitor_name, $row->visitor_email ?: '-', $row->visitor_phone ?: '-', $row->institution_name ?: '-',
                $row->service_name, $row->service_code ?: '-',
            ];
            if (! $this->hideStaff) {
                $record[] = $row->staff_name ?: '-';
            }
            array_push($record, $row->status, $row->purpose ?: '-', $row->meeting_result ?: '-', $row->follow_up ?: '-', $row->rating ?? '-', $row->comment ?: '-');
            $data[] = $record;
        }

        return $data;
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $lastRow = $sheet->getHighestDataRow();
            $lastColumn = $this->hideStaff ? 'T' : 'U';
            $sheet->mergeCells("A1:{$lastColumn}1");
            $sheet->freezePane('A6');
            $sheet->setAutoFilter("A5:{$lastColumn}{$lastRow}");
            $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle("A5:{$lastColumn}5")->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle("A5:{$lastColumn}5")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF00609B');
            $sheet->getStyle("A5:{$lastColumn}{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFD8E2EB');
            $sheet->getStyle("A5:{$lastColumn}{$lastRow}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
            foreach (['Q', 'R', 'S', 'U'] as $column) {
                $sheet->getColumnDimension($column)->setWidth(35);
            }
        }];
    }
}
