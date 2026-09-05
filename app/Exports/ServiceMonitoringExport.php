<?php

namespace App\Exports;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ServiceMonitoringExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithStyles
{
    /**
     * @param  Collection<int, array<string, mixed>>  $services
     * @param  array{start_date: string, end_date: string, service_id: ?string, search: string, sort: string}  $filters
     */
    public function __construct(
        private Collection $services,
        private array $filters,
        private string $serviceName,
    ) {}

    /** @return array<int, array<int, int|float|string|null>> */
    public function array(): array
    {
        $rows = [
            ['LAPORAN MONITORING LAYANAN'],
            ['DIREKTORAT SUMBER DAYA'],
            array_fill(0, 9, null),
            ['Periode:', $this->period()],
            ['Layanan:', $this->serviceName],
            array_fill(0, 9, null),
            ['No', 'Layanan', 'Kode Layanan', 'Kunjungan Langsung', 'Janji Temu', 'Total Aktivitas', 'Rating Rata-rata', 'Jumlah Feedback', 'Status Evaluasi'],
        ];

        foreach ($this->services as $index => $service) {
            $rows[] = [
                $index + 1,
                $service['name'],
                $service['code'],
                $service['direct_visits'],
                $service['appointments'],
                $service['total_activity'],
                $service['rating_average'],
                $service['feedback_count'],
                $this->evaluationLabel((string) $service['evaluation']),
            ];
        }

        return $rows;
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return ['G' => NumberFormat::FORMAT_NUMBER_00];
    }

    /** @return array<int|string, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        $lastRow = max(7, 7 + $this->services->count());
        $sheet->mergeCells('A1:I1');
        $sheet->mergeCells('A2:I2');
        $sheet->getStyle("A1:I{$lastRow}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle("A7:I{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->setColor(new Color('FFCBD5E1'));
        $sheet->getStyle('A7:I7')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF1E5F74');
        $sheet->getStyle('A7:I7')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle("A7:I{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B8:B{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);
        $sheet->getStyle("I8:I{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->getRowDimension(7)->setRowHeight(30);

        return [
            1 => ['font' => ['bold' => true, 'size' => 16], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]],
            2 => ['font' => ['bold' => true, 'size' => 12], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]],
            'A4:A5' => ['font' => ['bold' => true]],
        ];
    }

    private function period(): string
    {
        $format = fn (string $date): string => Carbon::parse($date)->locale('id')->translatedFormat('j F Y');

        return $format($this->filters['start_date']).' – '.$format($this->filters['end_date']);
    }

    private function evaluationLabel(string $evaluation): string
    {
        return match ($evaluation) {
            'no_data' => 'Belum Ada Data',
            'insufficient_data' => 'Data Belum Cukup',
            'attention' => 'Perlu Evaluasi',
            'good' => 'Baik',
            default => $evaluation,
        };
    }
}
