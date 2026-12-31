<?php

namespace App\Layanan;

use App\Models\Rekening;
use Illuminate\Support\Facades\DB;

/**
 * Hitungan anggaran per rekening.
 * Sisa riil = pagu - realisasi. Sisa tersedia = pagu - rencana - dalam proses - realisasi.
 */
class Anggaran
{
    public const PROSES = ['diajukan', 'dikembalikan', 'terverifikasi', 'draft_bku', 'terkirim'];

    public const REALISASI = ['selesai'];

    /** @return array{pagu:int,rencana:int,proses:int,realisasi:int,sisa_riil:int,sisa_tersedia:int} */
    public function ringkas(int $rekeningId): array
    {
        return $this->ringkasBanyak([$rekeningId])[$rekeningId];
    }

    public function ringkasBanyak(array $ids): array
    {
        $rinci = $this->perTim($ids);

        return Rekening::whereIn('id', $ids)->pluck('pagu', 'id')->map(function ($pagu, $id) use ($rinci) {
            $angka = ['pagu' => (int) $pagu, 'rencana' => 0, 'proses' => 0, 'realisasi' => 0];
            foreach ($rinci[$id] ?? [] as $tim) {
                foreach ($tim as $k => $v) {
                    $angka[$k] += $v;
                }
            }

            return $angka + [
                'sisa_riil' => $angka['pagu'] - $angka['realisasi'],
                'sisa_tersedia' => $angka['pagu'] - $angka['rencana'] - $angka['proses'] - $angka['realisasi'],
            ];
        })->all();
    }

    /**
     * Pemakaian per rekening per tim pelaksana.
     * Rencana = per kegiatan terbuka, max(0, estimasi - SPJ kegiatan itu yang sudah diajukan dan tidak batal).
     *
     * @return array<int, array<int, array{rencana:int,proses:int,realisasi:int}>>
     */
    public function perTim(array $ids): array
    {
        $hasil = [];
        $kosong = ['rencana' => 0, 'proses' => 0, 'realisasi' => 0];

        $spj = DB::table('spj')->join('kegiatan', 'kegiatan.id', '=', 'spj.kegiatan_id')
            ->whereIn('spj.rekening_id', $ids)
            ->whereIn('spj.status', [...self::PROSES, ...self::REALISASI])
            ->groupBy('spj.rekening_id', 'spj.kegiatan_id', 'kegiatan.tim_id', 'spj.status')
            ->selectRaw('spj.rekening_id, spj.kegiatan_id, kegiatan.tim_id, spj.status, sum(spj.nominal) as jumlah')
            ->get();

        $diajukan = [];
        foreach ($spj as $s) {
            $hasil[$s->rekening_id][$s->tim_id] ??= $kosong;
            $hasil[$s->rekening_id][$s->tim_id][in_array($s->status, self::REALISASI, true) ? 'realisasi' : 'proses'] += (int) $s->jumlah;
            $kunci = "{$s->kegiatan_id}|{$s->rekening_id}";
            $diajukan[$kunci] = ($diajukan[$kunci] ?? 0) + (int) $s->jumlah;
        }

        $estimasi = DB::table('kegiatan_estimasi as e')->join('kegiatan', 'kegiatan.id', '=', 'e.kegiatan_id')
            ->whereIn('e.rekening_id', $ids)->whereNull('kegiatan.ditutup_at')
            ->get(['e.rekening_id', 'e.kegiatan_id', 'kegiatan.tim_id', 'e.estimasi']);

        foreach ($estimasi as $e) {
            $hasil[$e->rekening_id][$e->tim_id] ??= $kosong;
            $hasil[$e->rekening_id][$e->tim_id]['rencana'] += max(0, (int) $e->estimasi - ($diajukan["{$e->kegiatan_id}|{$e->rekening_id}"] ?? 0));
        }

        return $hasil;
    }

    /**
     * Mengunci baris rekening (urut id, mencegah saling kunci). Wajib dipanggil di dalam transaksi
     * sebelum memeriksa sisa.
     */
    public function kunci(array $ids)
    {
        return Rekening::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }
}