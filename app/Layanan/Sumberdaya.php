<?php

namespace App\Layanan;

/**
 * Berkas BKU setahun (sekitar 2.500 baris x 54 kolom) tidak muat dalam batas bawaan PHP 128 MB.
 * Dipanggil hanya oleh impor dan ekspor BKU.
 */
class Sumberdaya
{
    private const MEMORI = 512 * 1024 * 1024;

    public static function lega(): void
    {
        $kini = ini_get('memory_limit');
        if ($kini !== '-1' && ini_parse_quantity($kini) < self::MEMORI) {
            ini_set('memory_limit', (string) self::MEMORI);
        }
        set_time_limit(180);
    }
}