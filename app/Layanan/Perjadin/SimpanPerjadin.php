<?php

namespace App\Layanan\Perjadin;

use App\Layanan\CocokJenis;
use App\Layanan\DaftarKegiatan;
use App\Models\JenisBelanja;
use App\Models\Kegiatan;
use App\Models\Perjadin;
use App\Models\Rekening;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SimpanPerjadin
{
    /** Isian yang menentukan biaya semua peserta; terkunci begitu satu SPJ diajukan. */
    private const BERSAMA = ['asal', 'tujuan', 'jarak_km', 'lebih_8_jam', 'tgl_berangkat', 'tgl_kembali', 'kendaraan', 'bbm_jenis', 'bbm_harga', 'tol', 'rekening_id'];

    public function __construct(private SpjPerjadin $spj, private DaftarKegiatan $kegiatan) {}

    /** Mendaftarkan kegiatan perjalanan dinas (estimasi = hasil hitungan) lalu menyimpan perjalanannya. */
    public function simpanBaru(User $u, array $data): Perjadin
    {
        return DB::transaction(function () use ($u, $data) {
            [$isian, $peserta] = $this->siapkan($data);
            $total = Hitung::hitung($isian, array_map(fn ($o) => ['nyata' => $o['nyata'] ?? []] + $o, $peserta), $isian['tarif'])['total'];
            abort_if($total < 1, 422, 'Perjalanan tanpa biaya tidak bisa didaftarkan.');

            $k = $this->kegiatan->buat($u, ($data['kegiatan'] ?? []) + [
                'jenis' => 'perjadin', 'judul' => mb_substr($data['maksud'], 0, 255),
                'tgl_mulai' => $data['tgl_berangkat'], 'tgl_selesai' => $data['tgl_kembali'],
                'estimasi' => [[$data['rekening_id'], $total]],
            ]);

            return $this->simpan($u, null, ['kegiatan_id' => $k->id] + $data);
        });
    }
    public function simpan(User $u, ?Perjadin $lama, array $data): Perjadin
    {
        return DB::transaction(function () use ($u, $lama, $data) {
            $p = $lama ? Perjadin::lockForUpdate()->findOrFail($lama->id) : new Perjadin;
            abort_if($lama && $p->pembuat_id !== $u->id, 403, 'Hanya pembuat perjalanan yang bisa mengubahnya.');

            [$isian, $peserta] = $this->siapkan($data, $lama ? $p : null);
            $this->periksaKegiatan($isian, $lama ? $p : null);
            if ($lama) {
                $this->periksaKunci($p, $isian, $peserta);
            }

            $p->forceFill($isian + ($lama ? [] : ['pembuat_id' => $u->id]))->save();

            $ada = $p->peserta()->get()->keyBy('user_id');
            foreach ($peserta as $o) {
                ($ada->pull($o['user_id']) ?? $p->peserta()->make())->forceFill($o)->save();
            }
            foreach ($ada as $keluar) {
                if ($keluar->spj) {
                    $this->spj->batalkan($u, $keluar->spj, 'Peserta dikeluarkan dari perjalanan.');
                }
                $keluar->delete();
            }
            $this->spj->sinkron($u, $p->refresh());

            return $p->refresh()->load('peserta.user');
        });
    }

    /** @return array{array, array} isian perjalanan dan peserta yang sudah dilengkapi dan diperiksa. */
    public function siapkan(array $data, ?Perjadin $lama = null): array
    {
        // Tarif disalin saat perjalanan dibuat; perubahan standar tidak menyentuh yang sudah ada.
        $tarif = $lama?->tarif ?? Tarif::ambil();
        $asal = $data['asal'];
        $tujuan = $data['tujuan'];
        $samaRute = $lama && $lama->asal === $asal && $lama->tujuan === $tujuan;

        abort_if($data['tgl_kembali'] < $data['tgl_berangkat'], 422, 'Tanggal kembali tidak boleh sebelum tanggal berangkat.');

        $jarak = Hitung::jarak($asal, $tujuan, $tarif) ?? $data['jarak_km'] ?? null;
        abort_if($jarak === null, 422, 'Jarak tujuan ini tidak ada di tabel. Isi jaraknya (km, satu arah).');

        $kendaraan = $data['kendaraan'];
        $bensin = null;
        if ($kendaraan !== 'umum') {
            $bensin = collect($tarif['bbm'])->firstWhere('jenis', $data['bbm_jenis'] ?? null);
            abort_unless($bensin, 422, 'Pilih jenis BBM.');
            abort_if($kendaraan === 'dinas' && ! $bensin['dinas'], 422, 'BBM bersubsidi tidak boleh untuk kendaraan plat merah.');
        }

        $isian = [
            'asal' => $asal, 'tujuan' => $tujuan, 'jarak_km' => (int) $jarak,
            'lebih_8_jam' => (bool) ($data['lebih_8_jam'] ?? false),
            'tgl_berangkat' => $data['tgl_berangkat'], 'tgl_kembali' => $data['tgl_kembali'],
            'maksud' => $data['maksud'] ?? '', 'dasar' => $data['dasar'] ?? '',
            'no_spt' => $data['no_spt'] ?? null, 'tgl_spt' => $data['tgl_spt'] ?? null,
            'kendaraan' => $kendaraan, 'bbm_jenis' => $bensin['jenis'] ?? null,
            'bbm_harga' => $bensin ? (int) ($data['bbm_harga'] ?? ($samaRute && $lama->bbm_jenis === $bensin['jenis'] ? $lama->bbm_harga : $bensin['harga'])) : 0,
            'tol' => $bensin ? (int) ($data['tol'] ?? ($samaRute ? $lama->tol : Hitung::tol($asal, $tujuan, $tarif))) : 0,
            'kegiatan_id' => $data['kegiatan_id'] ?? null, 'rekening_id' => $data['rekening_id'] ?? null,
            'tarif' => $tarif,
        ];

        return [$isian, $this->peserta($data['peserta'], $lama)];
    }

    /** SPJ yang sudah diajukan tidak boleh berubah lewat jalan memutar. */
    private function periksaKunci(Perjadin $p, array $isian, array $peserta): void
    {
        $terkunci = $p->peserta()->with('spj')->get()
            ->filter(fn ($o) => $o->spj && ! in_array($o->spj->status, [...SpjPerjadin::BISA_DIUBAH, 'batal'], true));
        if ($terkunci->isEmpty()) {
            return;
        }

        $sekarang = $p->attributesToArray();
        foreach (self::BERSAMA as $kolom) {
            abort_if($sekarang[$kolom] != $isian[$kolom], 422, 'Sudah ada SPJ yang diajukan, jadi tujuan, tanggal, kendaraan, BBM, tol, dan rekening terkunci.');
        }
        $baru = collect($peserta)->keyBy('user_id');
        foreach ($terkunci as $o) {
            $n = $baru->get($o->user_id);
            $berubah = ! $n || collect(['urut', 'menginap', 'hotel_harga', 'transport', 'nyata'])->contains(fn ($k) => $o->$k != $n[$k]);
            abort_if($berubah, 422, 'Peserta yang SPJ-nya sudah diajukan tidak bisa diubah atau dikeluarkan.');
        }
    }

    private function peserta(array $daftar, ?Perjadin $lama): array
    {
        $ids = array_column($daftar, 'user_id');
        abort_if(count($ids) !== count(array_unique($ids)), 422, 'Ada peserta yang dipilih dua kali.');
        $akun = User::whereIn('id', $ids)->get()->keyBy('id');
        $sudah = $lama ? $lama->peserta()->pluck('tingkat', 'user_id') : collect();

        $hasil = [];
        foreach (array_values($daftar) as $i => $o) {
            $u = $akun->get($o['user_id']);
            abort_unless($u && ($u->aktif || $sudah->has($u->id)), 422, 'Peserta tidak ditemukan atau akunnya nonaktif.');
            $tingkat = $sudah->get($u->id) ?? $u->tingkat;
            abort_unless($tingkat, 422, "Tingkat biaya {$u->nama} belum diisi. Minta Admin mengisinya di menu Akun.");

            $nyata = [];
            foreach ($o['nyata'] ?? [] as $komponen => $n) {
                if (! isset($n['nominal'])) {
                    continue;
                }
                $tanpa = (bool) ($n['tanpa_bukti'] ?? false);
                $uraian = trim((string) ($n['uraian'] ?? ''));
                abort_if($tanpa && $uraian === '', 422, 'Biaya tanpa bukti wajib diberi uraian.');
                $nyata[$komponen] = ['nominal' => (int) $n['nominal'], 'tanpa_bukti' => $tanpa, 'uraian' => $uraian];
            }

            $hasil[] = [
                'user_id' => $u->id, 'urut' => $i + 1, 'tingkat' => $tingkat,
                'menginap' => (bool) ($o['menginap'] ?? false),
                'hotel_harga' => (int) ($o['hotel_harga'] ?? 0),
                'transport' => (int) ($o['transport'] ?? 0),
                'nyata' => $nyata ?: null,
            ];
        }

        return $hasil;
    }

    private function periksaKegiatan(array $isian, ?Perjadin $lama): void
    {
        $k = Kegiatan::findOrFail($isian['kegiatan_id']);
        abort_if($lama && $lama->kegiatan_id !== $k->id, 422, 'Kegiatan perjalanan tidak bisa diganti.');
        abort_if($k->jenis !== 'perjadin', 422, 'Kegiatan ini bukan perjalanan dinas.');
        abort_if(! $lama && $k->ditutup_at !== null, 422, 'Kegiatan sudah ditutup.');
        abort_unless(Rekening::whereKey($isian['rekening_id'])->where('tahun', $k->tahun)->exists(), 422, "Rekening harus dari anggaran tahun {$k->tahun}.");
        CocokJenis::periksa($isian['rekening_id'], JenisBelanja::where('kode', 'perjadin')->value('id'));
    }
}
