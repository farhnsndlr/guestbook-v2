<?php

namespace App\Services;

/**
 * Human-readable labels for visit statuses in Bahasa Indonesia.
 *
 * @ponytail: labels in one place; when i18n arrives, swap this for __() calls
 */
class VisitStatusLabel
{
    protected static array $labels = [
        'Created' => 'Menunggu Verifikasi',
        'Verified' => 'Menunggu Pelayanan',
        'Checked-in' => 'Menunggu Pelayanan',
        'Waiting' => 'Menunggu Pelayanan',
        'In Service' => 'Dalam Layanan',
        'Completed' => 'Selesai',
    ];

    public static function get(?string $status): string
    {
        return self::$labels[$status] ?? ($status ?? '—');
    }
}
