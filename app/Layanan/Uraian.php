<?php

namespace App\Layanan;

use App\Models\JenisBelanja;
use App\Models\Kegiatan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Menyusun kalimat URAIAN BKU dari templat jenis belanja. */
class Uraian
{
    public const UMUM = '{jenis} untuk {judul} tanggal {tanggal}';

    public static function susun(JenisBelanja $jenis, Kegiatan $kegiatan, ?array $rincian): string
    {
        $a = CarbonImmutable::parse(($rincian['tgl_a'] ?? null) ?: $kegiatan->tgl_mulai);
        $b = CarbonImmutable::parse(($rincian['tgl_b'] ?? null) ?: (($rincian['tgl_a'] ?? null) ?: $kegiatan->tgl_selesai));
        $b = $b->lessThan($a) ? $a : $b;
        $tujuan = trim((string) ($rincian['tempat'] ?? ''));

        $templat = $jenis->templat_uraian ?: self::UMUM;
        if ($tujuan === '' && str_contains($templat, '{tujuan}')) {
            $templat = self::UMUM;
        }

        $lama = (int) $a->diffInDays($b) + 1;
        // Nama jenis di tengah kalimat ditulis dengan huruf kecil.
        $namaJenis = str_starts_with($templat, '{jenis}') ? $jenis->nama : Str::lower($jenis->nama);

        return Str::limit(strtr($templat, [
            '{jenis}' => $namaJenis,
            '{judul}' => $kegiatan->judul,
            '{tanggal}' => Tanggal::rentang($a, $b),
            '{tujuan}' => $tujuan,
            '{lama}' => (string) $lama,
            '{lama_terbilang}' => Terbilang::dari($lama),
        ]), 997);
    }
}