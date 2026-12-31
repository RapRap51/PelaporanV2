<?php

namespace Database\Seeders;

use App\Models\Checklist;
use App\Models\JenisBelanja;
use App\Models\Kegiatan;
use App\Models\Penerima;
use App\Models\Rekening;
use App\Models\Spj;
use App\Models\Tim;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data contoh tahun 2026: akun, anggaran, target bulanan, kegiatan, dan SPJ di semua tahap.
 * Semuanya rekaan. Hanya untuk database sikeu_demo yang masih kosong:
 * php artisan migrate --seed --seeder=ContohSeeder
 */
class ContohSeeder extends Seeder
{
    private const TAHUN = 2026;

    /** [urutan tim, kode rekening, nama, pagu, kode jenis belanja, belanja per bulan] */
    private const REKENING = [
        [0, '510201010052', 'Belanja Makanan dan Minuman Rapat', 40_000_000, 'mamin', 2_500_000],
        [0, '510201010024', 'Belanja Alat Tulis Kantor', 6_000_000, 'atk', 400_000],
        [0, '510204010001', 'Belanja Perjalanan Dinas Biasa', 75_000_000, null, 0],
        [1, '510202010003', 'Honorarium Narasumber', 18_000_000, 'narasumber', 1_200_000],
        [2, '510201010026', 'Belanja Bahan Cetak', 9_000_000, 'cetak', 600_000],
    ];

    private const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public function run(): void
    {
        if (DB::connection()->getDatabaseName() !== 'sikeu_demo' || User::exists()) {
            throw new RuntimeException('ContohSeeder hanya untuk database sikeu_demo yang masih kosong.');
        }

        DB::transaction(function () {
            (new DemoSeeder)->run();
            $this->isi();
        });
    }

    private function isi(): void
    {
        $tim = Tim::orderBy('kode_sub')->pluck('id')->all();

        // Tim kedua dan ketiga belum punya pelaksana pada DemoSeeder.
        foreach ([1 => ['contoh.pelaksana2', 'Pelaksana Contoh Dua'], 2 => ['contoh.pelaksana3', 'Pelaksana Contoh Tiga']] as $urut => [$username, $nama]) {
            User::create(['username' => $username, 'nama' => $nama, 'password' => DemoSeeder::SANDI, 'harus_ganti' => false, 'tim_id' => $tim[$urut]]);
        }
        $pemilik = [
            User::firstWhere('username', 'demo.pelaksana'),
            User::firstWhere('username', 'contoh.pelaksana2'),
            User::firstWhere('username', 'contoh.pelaksana3'),
        ];
        $penerima = Penerima::orderBy('id')->get();

        foreach (self::REKENING as $i => [$urut, $kode, $nama, $pagu, $kodeJenis, $dasar]) {
            $rekening = Rekening::create(['tim_id' => $tim[$urut], 'tahun' => self::TAHUN, 'kode' => $kode, 'kode_rka' => Rekening::kodeRka($kode), 'nama' => $nama, 'pagu_murni' => $pagu, 'pagu' => $pagu]);

            $perBulan = intdiv($pagu, 12);
            foreach (range(1, 12) as $bulan) {
                DB::table('rak')->insert(['rekening_id' => $rekening->id, 'bulan' => $bulan, 'nilai' => $bulan < 12 ? $perBulan : $pagu - 11 * $perBulan]);
            }

            if ($kodeJenis === null) {
                continue; // Perjalanan dinas dicoba sendiri lewat tombol "+ Perjalanan Dinas".
            }

            $jenis = JenisBelanja::firstWhere('kode', $kodeJenis);
            foreach (self::BULAN as $b => $namaBulan) {
                $this->buatSpj($rekening, $jenis, $pemilik[$urut], $penerima[$i % $penerima->count()], $b + 1, $namaBulan, $this->status($b + 1, $i), $dasar + ($b % 3 - 1) * intdiv($dasar, 10));
            }
        }
    }

    /** Sepuluh bulan pertama selesai; dua bulan terakhir tersebar di semua tahap. */
    private function status(int $bulan, int $urut): string
    {
        return match (true) {
            $bulan <= 10 => 'selesai',
            $bulan === 11 => ['terkirim', 'draft_bku', 'dikembalikan', 'terverifikasi', 'diajukan'][$urut],
            default => ['draf', 'diajukan', 'draf', 'draf', 'diajukan'][$urut],
        };
    }

    private function buatSpj(Rekening $rekening, JenisBelanja $jenis, User $pemilik, Penerima $penerima, int $bulan, string $namaBulan, string $status, int $nominal): void
    {
        $tanggal = sprintf('%d-%02d-%02d', self::TAHUN, $bulan, 10);
        $judul = "Rapat koordinasi {$rekening->nama} bulan $namaBulan";

        $kegiatan = Kegiatan::forceCreate([
            'tim_id' => $rekening->tim_id, 'pembuat_id' => $pemilik->id, 'tahun' => self::TAHUN, 'jenis' => 'rapat',
            'judul' => $judul, 'tgl_mulai' => $tanggal, 'tgl_selesai' => $tanggal, 'mendesak' => false,
            'ditutup_at' => $status === 'selesai' ? $tanggal : null,
        ]);

        $spj = Spj::forceCreate([
            'kegiatan_id' => $kegiatan->id, 'rekening_id' => $rekening->id, 'jenis_belanja_id' => $jenis->id,
            'pemilik_id' => $pemilik->id, 'penerima_id' => $penerima->id,
            'penerima_nama' => $status === 'draf' ? null : $penerima->nama,
            'uraian' => "{$rekening->nama} untuk $judul (data contoh)",
            'nominal' => $nominal, 'bayar' => 'TUNAI', 'metode' => 'GU', 'epurch' => false, 'tgl_lunas' => $tanggal,
            'status' => $status, 'dikirim_at' => in_array($status, ['draf', 'dikembalikan'], true) ? null : $tanggal,
        ]);

        // Draf dibiarkan tanpa dokumen agar unggah bisa dicoba; sisanya ditandai tidak berlaku.
        if ($status !== 'draf') {
            foreach (Checklist::untuk($spj) as $dokumen) {
                DB::table('spj_dokumen')->insert(['spj_id' => $spj->id, 'checklist_id' => $dokumen->id, 'tidak_berlaku' => true, 'catatan' => 'Data contoh, tanpa berkas']);
            }
        }
    }
}
