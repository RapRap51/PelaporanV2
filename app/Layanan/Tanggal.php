<?php

namespace App\Layanan;

use Carbon\CarbonInterface;

class Tanggal
{
    public const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public static function panjang(CarbonInterface $t): string
    {
        return $t->day.' '.self::BULAN[$t->month].' '.$t->year;
    }

    public static function rentang(CarbonInterface $a, CarbonInterface $b): string
    {
        if ($b->lessThanOrEqualTo($a)) {
            return self::panjang($a);
        }
        if ($a->year !== $b->year) {
            return self::panjang($a).' s.d. '.self::panjang($b);
        }

        return $a->day.($a->month === $b->month ? '' : ' '.self::BULAN[$a->month]).' s.d. '.self::panjang($b);
    }
}