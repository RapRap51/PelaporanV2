<?php

namespace App\Layanan\Perjadin;

use Illuminate\Support\Facades\DB;

/** Tarif standar perjalanan dinas: bawaan dari berkas, ditimpa oleh isian di Pengaturan. */
class Tarif
{
    public static function ambil(): array
    {
        $nilai = DB::table('pengaturan')->where('kunci', 'perjadin')->value('nilai');

        return $nilai
            ? json_decode($nilai, true)
            : json_decode(file_get_contents(database_path('data/tarif-perjadin.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function simpan(array $ubah): array
    {
        return DB::transaction(function () use ($ubah) {
            $t = self::ambil();
            foreach ($ubah['bbm'] ?? [] as $baru) {
                foreach ($t['bbm'] as &$b) {
                    if ($b['jenis'] === $baru['jenis']) {
                        $b['harga'] = (int) $baru['harga'];
                    }
                }
                unset($b);
            }
            foreach (['harian', 'hotel', 'jarak'] as $kunci) {
                foreach ($ubah[$kunci] ?? [] as $k => $v) {
                    $t[$kunci][$k] = (int) $v;
                }
            }
            foreach ($ubah['tol'] ?? [] as $r) {
                $t['tol'] = array_values(array_filter($t['tol'], fn ($x) => ! (
                    ($x['a'] === $r['a'] && $x['b'] === $r['b']) || ($x['a'] === $r['b'] && $x['b'] === $r['a'])
                )));
                $t['tol'][] = ['a' => $r['a'], 'b' => $r['b'], 'tarif' => (int) $r['tarif']];
            }
            foreach (['lumpsum_persen', 'km_per_liter'] as $kunci) {
                if (isset($ubah[$kunci])) {
                    $t[$kunci] = (int) $ubah[$kunci];
                }
            }
            DB::table('pengaturan')->updateOrInsert(['kunci' => 'perjadin'], ['nilai' => json_encode($t)]);

            return $t;
        });
    }
}
