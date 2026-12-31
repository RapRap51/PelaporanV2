<?php

namespace Database\Seeders;

use App\Layanan\Uraian;
use App\Models\Checklist;
use App\Models\JenisBelanja;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Jenis belanja, daftar dokumen, dan verifikator awal. Aman dijalankan berulang. */
class JenisBelanjaSeeder extends Seeder
{
    /** kode => [nama, grup dokumen, username verifikator awal] */
    private const JENIS = [
        'perjadin' => ['Perjalanan dinas', 'perjadin', 'verifikator.satu'],
        'atk' => ['Alat tulis kantor', 'rutin', 'verifikator.satu'],
        'kertas' => ['Kertas dan cover', 'rutin', 'verifikator.satu'],
        'tinta' => ['Tinta dan bahan komputer', 'rutin', 'verifikator.satu'],
        'cetak' => ['Bahan cetak', 'rutin', 'verifikator.satu'],
        'pemeliharaan' => ['Pemeliharaan', 'lain', 'verifikator.satu'],
        'pengiriman' => ['Pengiriman surat/paket', 'lain', 'verifikator.satu'],
        'mamin' => ['Makanan dan minuman', 'mamin', 'verifikator.dua'],
        'tenaga_kasar' => ['Jasa tenaga kasar', 'mamin', 'verifikator.dua'],
        'narasumber' => ['Narasumber/moderator', 'honor', 'verifikator.tiga'],
        'tenaga_ahli' => ['Jasa tenaga ahli', 'jasa', 'verifikator.tiga'],
        'lisensi' => ['Langganan aplikasi/lisensi', 'jasa', 'verifikator.tiga'],
        'honor_tim' => ['Honorarium tim pelaksana', 'honor', null],
        'jasa_video' => ['Jasa video/iklan', 'jasa', null],
        'gaji_pppk' => ['Gaji PPPK', 'lain', null],
        'iuran_pppk' => ['Iuran PPPK', 'lain', null],
        'lainnya' => ['Belanja lainnya', 'lain', null],
    ];

    private const TEMPLAT = [
        'perjadin' => 'Biaya perjalanan dinas ke {tujuan} selama {lama} ({lama_terbilang}) hari pada tanggal {tanggal}',
        'mamin' => 'Belanja makanan dan minuman {judul} tanggal {tanggal}',
        'atk' => 'Pembelian {jenis} untuk {judul} tanggal {tanggal}',
        'kertas' => 'Pembelian {jenis} untuk {judul} tanggal {tanggal}',
        'tinta' => 'Pembelian {jenis} untuk {judul} tanggal {tanggal}',
        'cetak' => 'Pembelian {jenis} untuk {judul} tanggal {tanggal}',
        'narasumber' => 'Honorarium narasumber/moderator {judul} tanggal {tanggal}',
        'honor_tim' => '{jenis} {judul} tanggal {tanggal}',
    ];

    public function run(): void
    {
        foreach (self::JENIS as $kode => [$nama, $grup, $username]) {
            $jenis = JenisBelanja::firstOrCreate(['kode' => $kode], ['nama' => $nama, 'grup' => $grup]);
            if (! $jenis->templat_uraian) {
                $jenis->update(['templat_uraian' => self::TEMPLAT[$kode] ?? Uraian::UMUM]);
            }
            if (! $jenis->verifikator_id && $username && $u = User::firstWhere('username', $username)) {
                $jenis->update(['verifikator_id' => $u->id]);
            }
        }

        $daftar = json_decode(file_get_contents(database_path('data/checklist.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($daftar as $grup => $dokumen) {
            foreach ($dokumen as $d) {
                Checklist::firstOrCreate(['grup' => $grup, 'kode' => $d['k']], ['nama' => $d['n'], 'syarat' => $d['bila']]);
            }
        }
    }
}