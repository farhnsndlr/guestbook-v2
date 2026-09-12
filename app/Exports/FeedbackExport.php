<?php

namespace App\Exports;

use App\Models\Feedback;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class FeedbackExport implements Export, FromArray, ShouldAutoSize, WithEvents
{
    /** @param Collection<int, Feedback> $feedback */
    public function __construct(private Collection $feedback, private string $period) {}

    /** @return array<int, array<int, int|string>> */
    public function array(): array
    {
        $rows = [['LAPORAN FEEDBACK'], ['Periode', $this->period], ['Diekspor', now('Asia/Jakarta')->format('d/m/Y H:i').' WIB'], [], ['No', 'Tanggal', 'Nama Pengunjung', 'Instansi', 'Layanan', 'Pegawai', 'Rating', 'Komentar', 'Jenis Kunjungan', 'Nomor Kunjungan', 'Nomor Janji Temu']];
        foreach ($this->feedback as $index => $feedback) {
            $parent = $feedback->visit ?? $feedback->appointment;
            $rows[] = [
                $index + 1,
                $feedback->submitted_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
                $parent?->visitor?->name ?? '-',
                $parent?->visitor?->institution_name ?? '-',
                $parent?->service?->name ?? '-',
                $parent?->staff?->name ?? '-',
                $feedback->rating,
                $feedback->comment ?? '-',
                $feedback->visit ? ($feedback->visit->visit_source ?? 'Kunjungan Langsung') : 'Janji Temu',
                $feedback->visit?->queue_number ? ($feedback->visit->queue_type ?? 'A').'-'.str_pad((string) $feedback->visit->queue_number, 2, '0', STR_PAD_LEFT) : '-',
                $feedback->appointment_id ?? '-',
            ];
        }

        return $rows;
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $lastRow = $sheet->getHighestDataRow();
            $sheet->mergeCells('A1:K1');
            $sheet->freezePane('A6');
            $sheet->setAutoFilter("A5:K{$lastRow}");
            $sheet->getStyle('A1:K1')->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle('A5:K5')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle('A5:K5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF00609B');
            $sheet->getStyle("A5:K{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFD8E2EB');
            $sheet->getStyle("A5:K{$lastRow}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
            $sheet->getColumnDimension('H')->setWidth(45);
        }];
    }
}
