<?php

namespace Tests\Unit;

use App\Models\Attendance;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AttendanceLateLabelTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'nol' => [0, '0 menit'],
            'negatif' => [-5, '0 menit'],
            'null' => [null, '0 menit'],
            'menit saja' => [45, '45 menit'],
            'pas satu jam' => [60, '1 jam'],
            'jam dan menit' => [80, '1 jam 20 menit'],
            'contoh laporan 684m' => [684, '11 jam 24 menit'],
        ];
    }

    #[DataProvider('cases')]
    public function test_late_label_dalam_jam_dan_menit(?int $minutes, string $expected): void
    {
        $this->assertSame($expected, Attendance::lateLabel($minutes));
    }
}
