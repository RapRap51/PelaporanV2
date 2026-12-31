<?php

namespace App\Layanan;

use App\Models\Checklist;
use App\Models\Spj;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Seluruh perpindahan status SPJ. Urutan periksa: status (422), hak (403), syarat (422). */
class AlurSpj
{
    private const ALUR = [
        'ajukan' => [['draf', 'dikembalikan'], 'diajukan'],
        'verifikasi' => [['diajukan'], 'terverifikasi'],
        'validasi' => [['terverifikasi'], 'draft_bku'],
        'kembalikan' => [['diajukan', 'terverifikasi'], 'dikembalikan'],
        'batal' => [['draf', 'dikembalikan'], 'batal'],
        'selesai' => [['terkirim'], 'selesai'],
        'koreksi' => [['terkirim', 'selesai'], 'dikembalikan'],
    ];

    private const WAJIB_CATATAN = ['kembalikan', 'batal', 'koreksi'];

    public const AKSI = ['ajukan', 'verifikasi', 'validasi', 'kembalikan', 'batal', 'selesai', 'koreksi'];

    public function __construct(private Anggaran $anggaran) {}

    /** @return string[] tindakan yang boleh dilakukan akun ini sekarang, dengan aturan yang sama dengan jalankan(). */
    public function aksiTersedia(Spj $spj, User $u): array
    {
        return array_values(array_filter(
            self::AKSI, fn ($aksi) => in_array($spj->status, self::ALUR[$aksi][0], true) && $this->berhak($u, $spj, $aksi),
        ));
    }

    /** @return string[] posisi berkas fisik yang boleh dicatat akun ini ("berkas sudah saya terima"). */
    public function bisaTerima(Spj $spj, User $u): array
    {
        if ($spj->status === 'batal') {
            return [];
        }

        return array_keys(array_filter([
            'pelaksana' => $spj->pemilik_id === $u->id,
            'keuangan' => $spj->jenisBelanja->verifikatorAktif()?->id === $u->id,
            'ketua_tim' => $u->punya('ketua_tim') && $u->tim_id === $spj->kegiatan->tim_id,
        ]));
    }

    public function terimaBerkas(Spj $spj, string $posisi, User $u): Spj
    {
        return DB::transaction(function () use ($spj, $posisi, $u) {
            $spj = Spj::lockForUpdate()->findOrFail($spj->id);
            abort_if($spj->status === 'batal', 422, 'SPJ ini sudah dibatalkan.');
            abort_unless(in_array($posisi, $this->bisaTerima($spj, $u), true), 403, 'Hanya penerima berkas yang bisa mencatatnya.');

            $spj->forceFill(['posisi_berkas' => $posisi])->save();
            $spj->catat($u, 'terima_berkas', $posisi);

            return $spj->refresh();
        });
    }

    public function jalankan(Spj $spj, string $aksi, User $u, array $data = []): Spj
    {
        abort_unless(isset(self::ALUR[$aksi]), 422, 'Aksi tidak dikenal.');

        return DB::transaction(function () use ($spj, $aksi, $u, $data) {
            $spj = Spj::lockForUpdate()->findOrFail($spj->id);
            [$dari, $ke] = self::ALUR[$aksi];
            abort_unless(in_array($spj->status, $dari, true), 422, "Aksi ini tidak bisa dilakukan pada SPJ berstatus {$spj->status}.");
            abort_unless($this->berhak($u, $spj, $aksi), 403, 'Akun Anda tidak berwenang untuk tindakan ini.');

            $catatan = trim((string) ($data['catatan'] ?? ''));
            abort_if(in_array($aksi, self::WAJIB_CATATAN, true) && $catatan === '', 422, 'Catatan wajib diisi.');

            if ($aksi === 'ajukan') {
                $this->periksaPengajuan($spj);
            }
            if ($aksi === 'verifikasi') {
                $this->centangFisik($spj, $data['fisik'] ?? []);
            }
            if ($ke === 'dikembalikan') {
                DB::table('spj_dokumen')->where('spj_id', $spj->id)->update(['fisik' => false]);
            }

            $spj->forceFill(['status' => $ke]
                + ($ke === 'dikembalikan' ? ['dikirim_at' => null] : [])
                + ($aksi === 'verifikasi' ? ['posisi_berkas' => 'keuangan'] : [])
                // Nama disalin saat diajukan, agar perubahan data master tidak mengubah BKU yang sudah ada.
                + ($aksi === 'ajukan' ? ['penerima_nama' => $spj->penerima->nama] : []))->save();

            // Sisa diperiksa setelah status berubah: rencana kegiatan sudah berpindah ke Dalam Proses,
            // sehingga tidak terhitung dua kali. Bila minus, seluruh transaksi dibatalkan.
            if ($aksi === 'ajukan') {
                $sisa = $this->anggaran->ringkas($spj->rekening_id)['sisa_tersedia'];
                abort_if($sisa < 0, 422, 'Nominal melebihi sisa tersedia rekening ini (kurang Rp'.number_format(-$sisa, 0, ',', '.').').');
                app(Rak::class)->periksaBatas($spj);
            }

            $spj->catat($u, $aksi, $catatan);

            return $spj->refresh();
        });
    }

    private function berhak(User $u, Spj $spj, string $aksi): bool
    {
        $pemilik = $spj->pemilik_id === $u->id;
        $verifikator = fn () => $spj->jenisBelanja->verifikatorAktif()?->id === $u->id;
        $ketua = fn () => $u->punya('ketua_tim') && $u->tim_id === $spj->kegiatan->tim_id;

        return match ($aksi) {
            'ajukan' => $pemilik,
            // Bila akun pemilik nonaktif, SPJ-nya tidak boleh tersangkut: Admin atau Ketua Tim boleh membatalkan.
            'batal' => $pemilik || (! User::whereKey($spj->pemilik_id)->value('aktif') && ($u->punya('admin') || $ketua())),
            'verifikasi', 'selesai', 'koreksi' => $verifikator(),
            'validasi' => $ketua(),
            'kembalikan' => $spj->status === 'diajukan' ? $verifikator() : $ketua(),
        };
    }

    private function periksaPengajuan(Spj $spj): void
    {
        // Yang dikembalikan sudah dihitung Dalam Proses, jadi tetap boleh diajukan lagi.
        abort_if($spj->status === 'draf' && $spj->kegiatan->ditutup_at !== null, 422, 'Kegiatan sudah ditutup.');
        CocokJenis::periksa($spj->rekening_id, $spj->jenis_belanja_id);
        abort_unless($spj->jenisBelanja->verifikatorAktif(), 422, 'Verifikator jenis belanja ini belum ditetapkan.');
        abort_unless($spj->tgl_lunas, 422, 'Isi tanggal lunas lebih dulu.');
        abort_unless($spj->penerima_id, 422, 'Pilih penerima lebih dulu.');

        $this->periksaDokumen($spj);
        $this->anggaran->kunci([$spj->rekening_id]);
    }

    /** Setiap dokumen yang berlaku harus punya berkas, atau ditandai tidak berlaku beserta alasannya. */
    private function periksaDokumen(Spj $spj, string $saran = ''): void
    {
        $terpenuhi = DB::table('spj_dokumen')->where('spj_id', $spj->id)
            ->where(fn ($q) => $q->whereNotNull('berkas_id')->orWhere('tidak_berlaku', true))
            ->pluck('checklist_id')->all();
        $kurang = Checklist::untuk($spj)->whereNotIn('id', $terpenuhi)->pluck('nama');
        abort_if($kurang->isNotEmpty(), 422, 'Dokumen belum diunggah: '.$kurang->implode(', ').'.'.$saran);
    }

    private function centangFisik(Spj $spj, array $fisik): void
    {
        // Checklist bisa bertambah setelah diajukan, jadi kelengkapan berkas diperiksa lagi.
        $this->periksaDokumen($spj, ' Kembalikan SPJ agar pelaksana melengkapinya.');

        $tidakBerlaku = DB::table('spj_dokumen')->where('spj_id', $spj->id)->where('tidak_berlaku', true)->pluck('checklist_id');
        $perlu = Checklist::untuk($spj)->pluck('id')->diff($tidakBerlaku);
        abort_if($perlu->diff($fisik)->isNotEmpty(), 422, 'Berkas fisik belum lengkap dicentang.');

        foreach ($perlu as $id) {
            DB::table('spj_dokumen')->updateOrInsert(['spj_id' => $spj->id, 'checklist_id' => $id], ['fisik' => true]);
        }
    }

    /** Nama pihak yang sedang ditunggu, untuk dasbor. */
    public static function menunggu(Spj $spj): string
    {
        return match ($spj->status) {
            'draf', 'dikembalikan' => $spj->pemilik->nama,
            'diajukan', 'terkirim' => $spj->jenisBelanja->verifikator?->nama ?? 'Verifikator belum ditetapkan',
            'terverifikasi' => User::where('tim_id', $spj->kegiatan->tim_id)->where('aktif', true)
                ->whereExists(fn ($q) => $q->from('user_fungsi')->whereColumn('user_id', 'users.id')->where('fungsi', 'ketua_tim'))
                ->pluck('nama')->implode(', ') ?: 'Ketua Tim belum ditetapkan',
            'draft_bku' => 'Pengelola Keuangan',
            default => '-',
        };
    }
}