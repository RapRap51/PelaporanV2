<?php

namespace App\Layanan\Anggaran;

use App\Models\Rekening;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Satu-satunya jalan mengubah pagu: dipakai impor dan input manual. */
class UbahPagu
{
    /**
     * @param  array<int, array{tim_id:int, tahun:int, kode:string, nama:string, pagu:int}>  $baris
     * @return array<int, array{rekening_id:int, status:string, pagu_lama:int, pagu_baru:int}> berindeks sama dengan $baris
     */
    public function terapkan(array $baris, string $jenis, string $sumber, ?User $u, string $dasar, ?string $berkasId): array
    {
        return DB::transaction(function () use ($baris, $jenis, $sumber, $u, $dasar, $berkasId) {
            $hasil = [];
            foreach ($baris as $i => $b) {
                $kunci = ['tim_id' => $b['tim_id'], 'tahun' => $b['tahun'], 'kode' => $b['kode']];
                $r = Rekening::where($kunci)->lockForUpdate()->first();
                $status = self::status($r, $b['pagu'], $jenis);
                $lama = $r?->pagu ?? 0;

                $r ??= new Rekening($kunci + ['pagu_murni' => 0]);
                $r->fill(['nama' => $b['nama'], 'kode_rka' => Rekening::kodeRka($b['kode']), 'pagu' => $b['pagu']]);
                if ($jenis === 'murni') {
                    $r->pagu_murni = $b['pagu'];
                }
                $r->save();

                if ($status !== 'tetap') {
                    DB::table('anggaran_riwayat')->insert([
                        'rekening_id' => $r->id, 'jenis' => $jenis, 'sumber' => $sumber,
                        'pagu_lama' => $lama, 'pagu_baru' => $b['pagu'], 'dasar' => $dasar,
                        'berkas_id' => $berkasId, 'user_id' => $u?->id,
                    ]);
                }

                $hasil[$i] = ['rekening_id' => $r->id, 'status' => $status, 'pagu_lama' => $lama, 'pagu_baru' => $b['pagu']];
            }

            return $hasil;
        });
    }

    public static function status(?Rekening $r, int $pagu, string $jenis): string
    {
        return match (true) {
            $r === null => 'baru',
            $r->pagu !== $pagu || ($jenis === 'murni' && $r->pagu_murni !== $pagu) => 'berubah',
            default => 'tetap',
        };
    }
}