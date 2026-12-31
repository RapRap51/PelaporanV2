<?php

namespace App\Layanan;

use App\Models\Spj;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Draft BKU terbentuk sendiri dari SPJ. Syaratnya bukan hanya status: SPJ harus punya riwayat
 * verifikasi dan validasi sesudah pengembalian terakhir.
 */
class DraftBku
{
    public const STATUS = ['draft_bku', 'terkirim', 'selesai'];

    public function baris(int $tahun, ?int $bulan): Collection
    {
        return $this->sah(Spj::with('kegiatan', 'rekening.tim', 'jenisBelanja', 'penerima'))
            ->whereIn('status', self::STATUS)
            ->whereRelation('kegiatan', 'tahun', $tahun)
            ->when($bulan, fn ($q) => $q->whereMonth('tgl_lunas', $bulan))
            ->orderBy('tgl_lunas')->orderBy('id')->get();
    }

    /** Seluruh permintaan ditolak bila satu id saja bukan draft BKU yang sah. */
    public function kirim(array $ids, User $u): int
    {
        return DB::transaction(function () use ($ids, $u) {
            $spj = $this->sah(Spj::whereIn('id', $ids))->where('status', 'draft_bku')->lockForUpdate()->get();
            abort_if($spj->count() !== count($ids), 422, 'Ada SPJ yang bukan draft BKU. Tidak ada yang dikirim.');

            foreach ($spj as $s) {
                $s->forceFill(['status' => 'terkirim', 'dikirim_at' => now()])->save();
                $s->catat($u, 'kirim');
            }

            return $spj->count();
        });
    }

    /**
     * Menandai baris yang diunduh. Baris yang sudah pernah diunduh hanya boleh diulang dengan sengaja,
     * agar tidak terjadi BKU ganda.
     */
    public function tandaiUnduh(array $ids, int $tahun, User $u, bool $ulang): void
    {
        DB::transaction(function () use ($ids, $tahun, $u, $ulang) {
            $spj = $this->sah(Spj::whereIn('id', $ids))->whereIn('status', self::STATUS)
                ->whereRelation('kegiatan', 'tahun', $tahun)->lockForUpdate()->get();
            abort_if($spj->count() !== count($ids), 422, 'Ada SPJ yang bukan baris BKU. Tidak ada yang diunduh.');
            $pernah = $spj->whereNotNull('diunduh_at')->count();
            abort_if($pernah && ! $ulang, 422, "$pernah baris sudah pernah diunduh.");

            foreach ($spj as $s) {
                $s->forceFill([
                    'diunduh_at' => now(), 'diunduh_oleh' => $u->id,
                    'diunduh_riwayat_id' => DB::table('riwayat')->where('spj_id', $s->id)->max('id'),
                ])->save();
            }
        });
    }

    /** Keterangan unduh tiap baris: kapan, oleh siapa, dan apakah SPJ-nya dikembalikan sesudah itu. */
    public function unduhan(Collection $baris): array
    {
        $nama = User::whereIn('id', $baris->pluck('diunduh_oleh')->filter())->pluck('nama', 'id');
        $balik = DB::table('riwayat')->whereIn('spj_id', $baris->pluck('id'))->whereIn('aksi', ['kembalikan', 'koreksi'])
            ->groupBy('spj_id')->selectRaw('spj_id, max(id) as id')->pluck('id', 'spj_id');

        return $baris->mapWithKeys(fn (Spj $s) => [$s->id => [
            'diunduh_at' => $s->diunduh_at, 'diunduh_nama' => $nama[$s->diunduh_oleh] ?? null,
            'berubah' => $s->diunduh_at !== null && ($balik[$s->id] ?? 0) > $s->diunduh_riwayat_id,
        ]])->all();
    }

    private function sah(Builder $q): Builder
    {
        foreach (['verifikasi', 'validasi'] as $aksi) {
            $q->whereRaw(
                "exists (select 1 from riwayat r where r.spj_id = spj.id and r.aksi = ? and r.id > coalesce(
                    (select max(k.id) from riwayat k where k.spj_id = spj.id and k.aksi in ('kembalikan', 'koreksi')), 0))",
                [$aksi],
            );
        }

        return $q;
    }
}