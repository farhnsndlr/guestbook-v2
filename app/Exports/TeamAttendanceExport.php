<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class TeamAttendanceExport extends StringValueBinder implements Export, FromArray, ShouldAutoSize, WithCustomValueBinder
{
    public function __construct(private readonly Collection $rows, private readonly string $date) {}

    public function array(): array
    {
        return [
            ['Tanggal', 'Kode Unit', 'Unit Kerja', 'Status', 'Dicatat Oleh', 'Waktu Pencatatan (WIB)'],
            ...$this->rows->map(fn (array $row): array => [
                $this->date,
                $row['code'],
                $row['name'],
                $row['attendance']?->status ?? 'unrecorded',
                $row['attendance']?->recordedBy?->name ?? '',
                $row['attendance']?->recorded_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '',
            ])->all(),
        ];
    }
}
