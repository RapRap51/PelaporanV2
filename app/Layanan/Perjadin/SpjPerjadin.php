<?php

namespace App\Layanan\Perjadin;

use App\Layanan\AlurSpj;
use App\Layanan\DrafSpj;
use App\Models\JenisBelanja;
use App\Models\Penerima;
use App\Models\Perjadin;
use App\Models\PerjadinPeserta;
use App\Models\Spj;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Satu SPJ per peserta. Nominal dan komponennya selalu berasal dari hitungan perjalanan. */
class SpjPerjadin
{
    public const BISA_DIUBAH = ['draf', 'dikembalikan'];

    private const ALAT = ['dinas' => 'Kendaraan dinas', 'pribadi' => 'Kendaraan pribadi', 'sewa' => 'Kendaraan sewa', 'umum' => 'Angkutan umum'];

    public function __construct(private DrafSpj $draf, private AlurSpj $alur) {}

    /** Membuat SPJ yang belum ada dan menyegarkan yang masih bisa diubah. */
    public function buat(User $u, Perjadin $p, array $isi): array
    {
        return DB::transaction(function () use ($u, $p, $isi) {
            // Baris perjalanan dikunci agar dua permintaan tidak membuat SPJ ganda.
            $p = Perjadin::lockForUpdate()->findOrFail($p->id);
            $p->load('peserta.user', 'peserta.spj');
            $hasil = $p->hitung()['peserta'];

            $spj = $dilewati = [];
            foreach ($p->peserta as $i => $o) {
                $ada = $o->spj && $o->spj->status !== 'batal' ? $o->spj : null;
                if ($hasil[$i]['total'] <= 0) {
                    $dilewati[] = $o->user->nama;

                    continue;
                }
                if ($ada) {
                    if (in_array($ada->status, self::BISA_DIUBAH, true)) {
                        $this->draf->ubah($u, $ada, $isi);
                    }
                    $spj[] = $ada->id;

                    continue;
                }
                $baru = $this->draf->buat($u, $isi + $this->data($p, $o, $hasil[$i]), $this->komponen($hasil[$i]));
                $o->forceFill(['spj_id' => $baru->id])->save();
                $spj[] = $baru->id;
            }

            return ['spj' => $spj, 'dilewati' => $dilewati];
        });
    }

    /** Menyesuaikan SPJ yang masih bisa diubah dengan hitungan terbaru. Dipanggil di dalam transaksi simpan. */
    public function sinkron(User $u, Perjadin $p): void
    {
        $p->load('peserta.user', 'peserta.spj');
        $hasil = $p->hitung()['peserta'];

        foreach ($p->peserta as $i => $o) {
            $spj = $o->spj;
            if (! $spj || ! in_array($spj->status, self::BISA_DIUBAH, true)) {
                continue;
            }
            if ($hasil[$i]['total'] <= 0) {
                $this->batalkan($u, $spj, 'Tidak ada biaya lagi pada rencana perjalanan.');

                continue;
            }
            $baru = $this->data($p, $o, $hasil[$i]);
            $komponen = $this->komponen($hasil[$i]);
            $ubah = [];
            foreach (['nominal', 'rekening_id'] as $kolom) {
                if ($spj->$kolom != $baru[$kolom]) {
                    $ubah[$kolom] = $baru[$kolom];
                }
            }
            // jsonb tidak menjaga urutan kunci, jadi dibandingkan longgar.
            if ($spj->rincian != $baru['rincian']) {
                $ubah += ['rincian' => $baru['rincian'], 'uraian' => ''];
            }
            if ($ubah === [] && $spj->komponen == $komponen) {
                continue;
            }
            $this->draf->ubah($u, $spj, $ubah, $komponen);
        }
    }

    public function batalkan(User $u, Spj $spj, string $alasan): void
    {
        if (in_array($spj->status, self::BISA_DIUBAH, true)) {
            $this->alur->jalankan($spj, 'batal', $u, ['catatan' => $alasan]);
        }
    }

    private function data(Perjadin $p, PerjadinPeserta $o, array $biaya): array
    {
        return [
            'kegiatan_id' => $p->kegiatan_id,
            'rekening_id' => $p->rekening_id,
            'jenis_belanja_id' => JenisBelanja::where('kode', 'perjadin')->value('id'),
            'penerima_id' => $this->penerima($o->user)->id,
            'nominal' => $biaya['total'],
            'rincian' => [
                'rangka' => mb_substr($p->maksud, 0, 255), 'tempat' => $p->tujuan,
                'tgl_a' => $p->tgl_berangkat->format('Y-m-d'), 'tgl_b' => $p->tgl_kembali->format('Y-m-d'),
                'no_spt' => $p->no_spt, 'tgl_spt' => $p->tgl_spt?->format('Y-m-d'), 'alat' => self::ALAT[$p->kendaraan],
            ],
        ];
    }

    private function komponen(array $biaya): array
    {
        return [
            'harian' => $biaya['harian'], 'transport' => $biaya['bbm'] + $biaya['transport'],
            'tol' => $biaya['tol'], 'inap' => $biaya['inap'],
        ];
    }

    private function penerima(User $u): Penerima
    {
        return ($u->nip ? Penerima::firstWhere('nip', $u->nip) : null)
            ?? Penerima::firstOrCreate(['nama' => $u->nama, 'jenis' => 'pegawai', 'nip' => $u->nip]);
    }
}
