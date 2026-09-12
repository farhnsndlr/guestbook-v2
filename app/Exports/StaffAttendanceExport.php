<?php

namespace App\Exports;

use App\Models\StaffAttendance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class StaffAttendanceExport implements Export, FromArray, ShouldAutoSize, WithEvents
{
    /** @param Collection<int, StaffAttendance> $attendances */
    public function __construct(private Collection $attendances, private string $period) {}

    /** @return array<int, array<int, int|string>> */
    public function array(): array
    {
        $rows = [
            ['LAPORAN KEHADIRAN PEGAWAI'],
            ['Periode', $this->period],
            ['Diekspor', now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y H:i').' WIB'],
            [],
            ['No', 'Tanggal', 'Layanan', 'Nama Pegawai', 'Jabatan', 'Status Kehadiran', 'Dicatat Oleh', 'Waktu Pencatatan'],
        ];

        $number = 1;
        foreach ($this->attendances as $attendance) {
            foreach ($attendance->staff->services as $service) {
                $rows[] = [
                    $number++,
                    $attendance->attendance_date->format('d/m/Y'),
                    $service->name,
                    $attendance->staff->name,
                    $attendance->staff->position?->name ?? '-',
                    $attendance->status->value === 'present' ? 'Hadir' : 'Tidak Hadir',
                    $attendance->recordedBy->name,
                    Carbon::parse($attendance->recorded_at)->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
                ];
            }
        }

        return $rows;
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $lastRow = $sheet->getHighestDataRow();
            $sheet->mergeCells('A1:H1');
            $sheet->freezePane('A6');
            $sheet->setAutoFilter("A5:H{$lastRow}");
            $sheet->getStyle('A1:H1')->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle('A5:H5')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle('A5:H5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF00609B');
            $sheet->getStyle("A5:H{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFD8E2EB');
            $sheet->getStyle("A5:H{$lastRow}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
            $sheet->getStyle("A5:A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }];
    }
}
