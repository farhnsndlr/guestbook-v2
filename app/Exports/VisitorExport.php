<?php

namespace App\Exports;

use App\Models\Visitor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class VisitorExport implements Export, FromArray, ShouldAutoSize, WithEvents
{
    /** @param Collection<int, Visitor> $visitors */
    public function __construct(private Collection $visitors, private ?string $startDate, private ?string $endDate) {}

    /** @return array<int, array<int, int|string|null>> */
    public function array(): array
    {
        $rows = [
            ['DATA PENGUNJUNG'],
            ['Periode Kunjungan', $this->period()],
            ['Diekspor', now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y H:i').' WIB'],
            [],
            ['No', 'Nama', 'Email', 'Nomor Telepon', 'Instansi', 'Jenis Kelamin', 'Jenis Identitas', 'Nomor Identitas', 'Status'],
        ];

        foreach ($this->visitors as $index => $visitor) {
            $rows[] = [
                $index + 1,
                $visitor->name,
                $visitor->contact_email ?: 'Email belum tersedia',
                $visitor->phone,
                $visitor->institution_name ?: '-',
                match ($visitor->gender) {
                    'L' => 'Laki-laki', 'P' => 'Perempuan', default => '-'
                },
                $visitor->identification_type ?: '-',
                $visitor->identification_number ?: '-',
                $visitor->is_active ? 'Aktif' : 'Tidak Aktif',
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
            $sheet->mergeCells('A1:I1');
            $sheet->freezePane('A6');
            $sheet->setAutoFilter("A5:I{$lastRow}");
            $sheet->getStyle('A1:I1')->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle('A5:I5')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle('A5:I5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF00609B');
            $sheet->getStyle("A5:I{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFD8E2EB');
            $sheet->getStyle("A5:I{$lastRow}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
            $sheet->getStyle("A5:A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            foreach (range(6, $lastRow) as $row) {
                foreach (['C', 'D', 'H'] as $column) {
                    $sheet->setCellValueExplicit("{$column}{$row}", (string) $sheet->getCell("{$column}{$row}")->getValue(), DataType::TYPE_STRING);
                }
            }
        }];
    }

    private function period(): string
    {
        if (! $this->startDate && ! $this->endDate) {
            return 'Semua Data';
        }

        $format = fn (?string $date): string => $date ? Carbon::parse($date)->locale('id')->translatedFormat('d F Y') : 'Awal Data';

        return $format($this->startDate).' – '.($this->endDate ? $format($this->endDate) : 'Sekarang');
    }
}
