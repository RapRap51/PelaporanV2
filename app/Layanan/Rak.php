<?php

namespace App\Layanan;

use App\Models\Rekening;
use App\Models\Spj;
use Illuminate\Support\Facades\DB;

/**
 * Rencana Anggaran Kas: jadwal penyerapan per bulan tiap rekening.
 * Bulan dan triwulan hanya target; batas keras dihitung per semester, sisa semester I terbawa.
 * Bulan pemakaian ditentukan tanggal lunas SPJ.
 */
class Rak
{
    /** @return array<int, int[]> dua belas nilai (indeks 0 = Januari), hanya untuk rekening yang sudah diisi. */
    public function rencana(array $ids): array
    {
        $hasil = [];
        foreach (DB::table('rak')->whereIn('rekening_id', $ids)->orderBy('bulan')->get() as $b) {
            $hasil[$b->rekening_id] ??= array_fill(0, 12, 0);
            $hasil[$b->rekening_id][$b->bulan - 1] = (int) $b->nilai;
        }

        return $hasil;
    }

    /** @return array<int, array{realisasi:int[], proses:int[]}> */
    public function pemakaian(array $ids): array
    {
        $tahun = Rekening::whereIn('id', $ids)->pluck('tahun', 'id');
        $kosong = ['realisasi' => array_fill(0, 12, 0), 'proses' => array_fill(0, 12, 0)];
        $hasil = array_fill_keys($ids, $kosong);

        $spj = DB::table('spj')->whereIn('rekening_id', $ids)->whereNotNull('tgl_lunas')
            ->whereIn('status', [...Anggaran::PROSES, ...Anggaran::REALISASI])
            ->get(['rekening_id', 'status', 'nominal', 'tgl_lunas']);

        foreach ($spj as $s) {
            $jenis = in_array($s->status, Anggaran::REALISASI, true) ? 'realisasi' : 'proses';
            $hasil[$s->rekening_id][$jenis][$this->indeksBulan($s->tgl_lunas, (int) $tahun[$s->rekening_id])] += (int) $s->nominal;
        }

        return $hasil;
    }

    /** @param int[] $bulan dua belas nilai */
    public function simpan(int $rekeningId, array $bulan): void
    {
        DB::table('rak')->upsert(
            array_map(fn ($i) => ['rekening_id' => $rekeningId, 'bulan' => $i + 1, 'nilai' => (int) $bulan[$i]], range(0, 11)),
            ['rekening_id', 'bulan'], ['nilai'],
        );
    }

    /** Dipanggil setelah status SPJ berubah, di dalam transaksi yang sudah mengunci rekeningnya. */
    public function periksaBatas(Spj $spj): void
    {
        $id = $spj->rekening_id;
        $rencana = $this->rencana([$id])[$id] ?? null;
        if ($rencana === null) {
            return;
        }
        $p = $this->pemakaian([$id])[$id];
        $pakai = array_map(fn ($a, $b) => $a + $b, $p['realisasi'], $p['proses']);
        $tahun = (int) Rekening::whereKey($id)->value('tahun');

        if ($this->indeksBulan($spj->tgl_lunas->format('Y-m-d'), $tahun) < 6) {
            $this->tolakBila(array_sum(array_slice($pakai, 0, 6)) - array_sum(array_slice($rencana, 0, 6)), 'semester I');
        }
        $this->tolakBila(array_sum($pakai) - array_sum($rencana), 'sampai semester II');
    }

    private function tolakBila(int $lebih, string $periode): void
    {
        abort_if($lebih > 0, 422, "Melampaui Target Anggaran $periode rekening ini (lebih Rp".number_format($lebih, 0, ',', '.').').');
    }

    /** Tanggal di luar tahun anggaran dihitung ke bulan pertama atau terakhir. */
    private function indeksBulan(string $tanggal, int $tahun): int
    {
        $y = (int) substr($tanggal, 0, 4);

        return $y < $tahun ? 0 : ($y > $tahun ? 11 : (int) substr($tanggal, 5, 2) - 1);
    }
}
