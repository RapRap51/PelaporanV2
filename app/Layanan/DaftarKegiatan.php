<?php

namespace App\Layanan;

use App\Models\Kegiatan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DaftarKegiatan
{
    public function __construct(private Anggaran $anggaran) {}

    /** @param array $data isian yang sudah divalidasi; estimasi = daftar [rekening_id, jumlah] */
    public function buat(User $u, array $data): Kegiatan
    {
        $mulai = CarbonImmutable::parse($data['tgl_mulai']);
        $selesai = CarbonImmutable::parse($data['tgl_selesai']);
        $hariIni = CarbonImmutable::today();
        $mendesak = (bool) ($data['mendesak'] ?? false);

        abort_if($selesai->lt($mulai), 422, 'Tanggal selesai tidak boleh sebelum tanggal mulai.');
        if ($mendesak) {
            abort_if(blank($data['alasan'] ?? null), 422, 'Kegiatan mendesak wajib mengisi alasan.');
            abort_if(blank($data['dasar_berkas_id'] ?? null), 422, 'Kegiatan mendesak wajib mengunggah dasar pelaksanaan.');
            $hari = config('sikeu.batas_mendesak');
            abort_if($hariIni->gt($selesai->addWeekdays($hari)), 422, "Batas mendaftarkan kegiatan mendesak ($hari hari kerja) sudah lewat.");
        } else {
            abort_if($mulai->lt($hariIni), 422, 'Tanggal sudah lewat. Hanya kegiatan mendesak yang boleh didaftarkan setelah dilaksanakan.');
        }

        $timId = $u->punya('koordinator') ? ($data['tim_id'] ?? null) : ($u->tim_id ?? $data['tim_id'] ?? null);
        abort_if(! $timId, 422, 'Pilih tim pelaksana kegiatan.');

        return DB::transaction(function () use ($u, $data, $mulai, $mendesak, $timId) {
            $estimasi = [];
            foreach ($data['estimasi'] as [$rekeningId, $jumlah]) {
                $estimasi[(int) $rekeningId] = (int) $jumlah;
            }

            $rekening = $this->anggaran->kunci(array_keys($estimasi));
            $angka = $this->anggaran->ringkasBanyak(array_keys($estimasi));
            foreach ($estimasi as $id => $jumlah) {
                abort_if(! isset($rekening[$id]), 422, 'Rekening tidak ditemukan.');
                abort_if($rekening[$id]->tahun !== $mulai->year, 422, "Rekening harus dari anggaran tahun {$mulai->year}.");
                abort_if(
                    $jumlah > $angka[$id]['sisa_tersedia'], 422,
                    "Estimasi melebihi sisa tersedia {$rekening[$id]->nama} (Rp".number_format($angka[$id]['sisa_tersedia'], 0, ',', '.').').',
                );
            }

            $k = new Kegiatan(collect($data)->only(['judul', 'jenis', 'tgl_mulai', 'tgl_selesai'])->all());
            $k->forceFill([
                'tim_id' => (int) $timId,
                'pembuat_id' => $u->id,
                'tahun' => $mulai->year,
                'mendesak' => $mendesak,
                'alasan' => $mendesak ? $data['alasan'] : null,
                'dasar_berkas_id' => $mendesak ? $data['dasar_berkas_id'] : null,
            ])->save();

            foreach ($estimasi as $id => $jumlah) {
                $k->estimasi()->create(['rekening_id' => $id, 'estimasi' => $jumlah]);
            }

            return $k;
        });
    }
}