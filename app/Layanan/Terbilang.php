<?php

namespace App\Layanan;

class Terbilang
{
    private const ANGKA = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

    public static function dari(int $n): string
    {
        return $n === 0 ? 'nol' : trim(preg_replace('/\s+/', ' ', self::sebut($n)));
    }

    private static function sebut(int $n): string
    {
        return match (true) {
            $n < 12 => self::ANGKA[$n],
            $n < 20 => self::sebut($n - 10).' belas',
            $n < 100 => self::sebut(intdiv($n, 10)).' puluh '.self::sebut($n % 10),
            $n < 200 => 'seratus '.self::sebut($n - 100),
            $n < 1000 => self::sebut(intdiv($n, 100)).' ratus '.self::sebut($n % 100),
            $n < 2000 => 'seribu '.self::sebut($n - 1000),
            $n < 1_000_000 => self::sebut(intdiv($n, 1000)).' ribu '.self::sebut($n % 1000),
            $n < 1_000_000_000 => self::sebut(intdiv($n, 1_000_000)).' juta '.self::sebut($n % 1_000_000),
            $n < 1_000_000_000_000 => self::sebut(intdiv($n, 1_000_000_000)).' miliar '.self::sebut($n % 1_000_000_000),
            default => self::sebut(intdiv($n, 1_000_000_000_000)).' triliun '.self::sebut($n % 1_000_000_000_000),
        };
    }
}