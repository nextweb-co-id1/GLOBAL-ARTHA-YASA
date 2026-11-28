<?php

namespace App\Exports;

use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/** Waktu (disimpan UTC) -> nilai tanggal/jam Excel dalam jam dinding WIB. */
final class ExportTime
{
    public const TIMEZONE = 'Asia/Jakarta';

    public static function wib(?\DateTimeInterface $at): float|int|null
    {
        return $at === null ? null : self::excel(CarbonImmutable::instance($at)->setTimezone(self::TIMEZONE)->format('Y-m-d H:i:s'));
    }

    /** Tanggal WIB (tanpa jam). */
    public static function wibDate(?\DateTimeInterface $at): float|int|null
    {
        return $at === null ? null : self::excel(CarbonImmutable::instance($at)->setTimezone(self::TIMEZONE)->format('Y-m-d'));
    }

    private static function excel(string $local): float|int
    {
        // Nilai Excel tidak punya zona waktu: simpan jam dinding WIB apa adanya.
        return Date::dateTimeToExcel(new \DateTime($local, new \DateTimeZone('UTC')));
    }
}
