<?php

namespace App\Layanan;

use App\Models\Kegiatan;
use App\Models\Spj;
use App\Models\Tim;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tugas yang belum selesai, dari yang paling lama menunggu.
 * Koordinator: seluruh substansi. Ketua Tim: timnya dan miliknya sendiri. Pengelola keuangan: jenis belanja
 * yang menjadi tugasnya. Pelaksana: yang harus ia kerjakan sendiri.
 */
class Peringatan
{
    /** Tindakan yang memulai masa tunggu baru; unggah atau ubah data tidak mengulang hitungan. */
    private const PINDAH = ['ajukan', 'verifikasi', 'validasi', 'kembalikan', 'koreksi', 'kirim'];

    private const TUGAS = [
        'draf' => 'Lengkapi dan ajukan', 'dikembalikan' => 'Perbaiki lalu ajukan lagi', 'diajukan' => 'Verifikasi',
        'terverifikasi' => 'Validasi', 'draft_bku' => 'Kirim ke BKU', 'terkirim' => 'Tandai selesai',
    ];

    /** Daftar notifikasi satu akun. */
    public function untuk(User $u, int $tahun): array
    {
        $koordinator = $u->punya('koordinator');
        $ketua = $u->punya('ketua_tim');

        return $this->semua($tahun)
            ->filter(fn (array $b) => $koordinator || $b['pemilik_id'] === $u->id || in_array($u->id, $b['oleh'], true)
                || ($ketua && $b['tim_id'] === $u->tim_id))
            /* Pemilik yang bukan Ketua Tim tidak diganggu oleh SPJ yang sedang dikerjakan orang lain. */
            ->filter(fn (array $b) => $koordinator || $ketua || $b['jenis'] === 'kegiatan' || in_array($u->id, $b['oleh'], true))
            ->map(fn (array $b) => ['giliran_saya' => in_array($u->id, $b['oleh'], true)] + $b)->values()->all();
    }

    /** Tanggungan per pegawai di bawah Koordinator atau Ketua Tim. */
    public function pegawai(User $u, int $tahun): array
    {
        $koordinator = $u->punya('koordinator');
        $anggota = User::where('aktif', true)->when(! $koordinator, fn ($q) => $q->where('tim_id', $u->tim_id))->orderBy('nama')->get();
        $tim = Tim::pluck('nama_tim', 'id');
        $semua = $this->semua($tahun);

        $kartu = $anggota->map(function (User $p) use ($u, $koordinator, $tim, $semua) {
            $tugas = $semua->filter(fn (array $b) => in_array($p->id, $b['oleh'], true)
                && ($koordinator || $b['tim_id'] === $u->tim_id || $b['pemilik_id'] === $p->id))->values();

            return [
                'id' => $p->id, 'nama' => $p->nama, 'tim' => $tim[$p->tim_id] ?? '-', 'tugas' => $tugas->all(),
                'menunggu_lain' => $semua->filter(fn (array $b) => $b['pemilik_id'] === $p->id && ! in_array($p->id, $b['oleh'], true))->count(),
            ];
        })
            /* Akun pengelola aplikasi (hanya admin, tanpa tim) bukan pegawai. Tetap tampil bila ada tanggungan. */
            ->reject(fn (array $k) => $k['tugas'] === [] && $k['menunggu_lain'] === 0
                && $anggota->find($k['id'])->tim_id === null
                && $anggota->find($k['id'])->punya('admin') && ! $anggota->find($k['id'])->punya('koordinator', 'ketua_tim', 'keuangan', 'ppkom'))
            ->sortByDesc(fn (array $k) => [$k['tugas'][0]['hari'] ?? -1, count($k['tugas'])])->values();

        return [
            'pegawai' => $kartu->all(),
            /* Misalnya jenis belanja yang belum punya verifikator: tanpa ini tugasnya hilang dari pantauan. */
            'tanpa_penanggung' => $semua->filter(fn (array $b) => $b['oleh'] === [] && ($koordinator || $b['tim_id'] === $u->tim_id))->values()->all(),
        ];
    }

    private function semua(int $tahun): Collection
    {
        return $this->spj($tahun)->concat($this->kegiatan($tahun))
            ->sortBy([['sejak', 'asc'], ['id', 'asc']])->values()
            ->map(fn (array $b) => ['hari' => (int) Carbon::parse($b['sejak'])->startOfDay()->diffInDays(today())] + $b);
    }

    private function spj(int $tahun): Collection
    {
        $semua = Spj::with('pemilik', 'jenisBelanja.verifikator', 'kegiatan')
            ->whereRelation('kegiatan', 'tahun', $tahun)->whereIn('status', array_keys(self::TUGAS))->get();
        $sejak = DB::table('riwayat')->whereIn('spj_id', $semua->pluck('id'))->whereIn('aksi', self::PINDAH)
            ->groupBy('spj_id')->selectRaw('spj_id, max(created_at) as waktu')->pluck('waktu', 'spj_id');
        $ketua = User::where('aktif', true)
            ->whereExists(fn ($q) => $q->from('user_fungsi')->whereColumn('user_id', 'users.id')->where('fungsi', 'ketua_tim'))
            ->get()->groupBy('tim_id')->map(fn ($g) => $g->pluck('id')->all());

        return $semua->toBase()->map(fn (Spj $s) => [
            'jenis' => 'spj', 'id' => $s->id, 'judul' => $s->uraian, 'tugas' => self::TUGAS[$s->status], 'nominal' => $s->nominal,
            'menunggu' => AlurSpj::menunggu($s), 'mendesak' => (bool) $s->kegiatan->mendesak,
            'tim_id' => $s->kegiatan->tim_id, 'pemilik_id' => $s->pemilik_id,
            'oleh' => match ($s->status) {
                'draf', 'dikembalikan' => [$s->pemilik_id],
                'diajukan', 'draft_bku', 'terkirim' => array_values(array_filter([$s->jenisBelanja->verifikatorAktif()?->id])),
                'terverifikasi' => $ketua[$s->kegiatan->tim_id] ?? [],
            },
            'sejak' => (string) ($sejak[$s->id] ?? $s->created_at),
        ]);
    }

    /** Kegiatan yang sudah lewat tetapi belum punya SPJ sama sekali. */
    private function kegiatan(int $tahun): Collection
    {
        $nama = User::pluck('nama', 'id');

        return Kegiatan::where('tahun', $tahun)->whereNull('ditutup_at')->whereDate('tgl_selesai', '<', today())
            ->whereNotExists(fn ($q) => $q->from('spj')->whereColumn('spj.kegiatan_id', 'kegiatan.id')->where('status', '!=', 'batal'))
            ->get()->toBase()->map(fn (Kegiatan $k) => [
                'jenis' => 'kegiatan', 'id' => $k->id, 'judul' => $k->judul, 'tugas' => 'Buat SPJ', 'nominal' => null,
                'menunggu' => $nama[$k->pembuat_id] ?? '-', 'mendesak' => (bool) $k->mendesak,
                'tim_id' => $k->tim_id, 'pemilik_id' => $k->pembuat_id, 'oleh' => [$k->pembuat_id],
                'sejak' => (string) $k->tgl_selesai,
            ]);
    }
}
