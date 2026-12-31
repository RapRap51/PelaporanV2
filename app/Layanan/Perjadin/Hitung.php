<?php

namespace App\Layanan\Perjadin;

use DateTimeImmutable;

/** Seluruh rumus biaya perjalanan dinas. Murni: tidak menyentuh database. */
class Hitung
{
    public static function hitung(array $p, array $peserta, array $tarif): array
    {
        $hari = (int) (new DateTimeImmutable($p['tgl_berangkat']))->diff(new DateTimeImmutable($p['tgl_kembali']))->days + 1;
        $jenis = $p['tujuan'] !== $p['asal'] ? 'luar' : ($p['lebih_8_jam'] ? 'dalam8' : 'dalamLe8');
        $kmPp = (int) $p['jarak_km'] * 2;
        $bermotor = $p['kendaraan'] !== 'umum';
        $liter = $bermotor ? $kmPp / $tarif['km_per_liter'] : 0;
        $bbm = (int) round($liter * (int) $p['bbm_harga']);

        $hasil = [];
        foreach (array_values($peserta) as $i => $o) {
            $nyata = fn (string $k, int $perkiraan) => isset($o['nyata'][$k]['nominal']) ? (int) $o['nyata'][$k]['nominal'] : $perkiraan;

            $malam = match ($jenis) {
                'luar' => max($hari - 1, 0),
                'dalam8' => $o['menginap'] ? max($hari - 1, 1) : 0,
                default => 0,
            };
            $standar = (int) ($tarif['hotel'][$o['tingkat']] ?? 0);
            $inap = match (true) {
                $malam === 0 => 0,
                (bool) $o['menginap'] => min($nyata('inap', (int) $o['hotel_harga'] * $malam), $standar * $malam),
                default => (int) round($standar * $tarif['lumpsum_persen'] / 100) * $malam,
            };

            $baris = [
                'harian' => $hari * (int) $tarif['harian'][$jenis],
                'bbm' => $bermotor ? $nyata('bbm', $i === 0 ? $bbm : 0) : 0,
                'tol' => $bermotor ? $nyata('tol', $i === 0 ? (int) $p['tol'] : 0) : 0,
                'transport' => $nyata('transport', $bermotor ? 0 : (int) $o['transport']),
                'inap' => $inap,
            ];
            $hasil[] = $baris + ['total' => array_sum($baris), 'malam' => $malam];
        }

        return [
            'jenis' => $jenis, 'hari' => $hari, 'km_pp' => $kmPp, 'liter' => round($liter, 2),
            'peserta' => $hasil, 'total' => array_sum(array_column($hasil, 'total')),
        ];
    }

    /** Jarak satu arah dalam km; null bila tidak ada di tabel. */
    public static function jarak(string $a, string $b, array $tarif): ?int
    {
        return $a === $b ? 0 : ($tarif['jarak']["$a|$b"] ?? $tarif['jarak']["$b|$a"] ?? null);
    }

    /** Tarif tol pulang-pergi; 0 bila rutenya tidak ada. */
    public static function tol(string $a, string $b, array $tarif): int
    {
        foreach ($tarif['tol'] as $r) {
            if (($r['a'] === $a && $r['b'] === $b) || ($r['a'] === $b && $r['b'] === $a)) {
                return 2 * (int) $r['tarif'];
            }
        }

        return 0;
    }
}
