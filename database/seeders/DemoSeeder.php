<?php

namespace Database\Seeders;

use App\Models\JenisBelanja;
use App\Models\Penerima;
use App\Models\Rekening;
use App\Models\Tim;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Data rekaan untuk mencoba tampilan. Menolak berjalan di luar database sikeu_demo. */
class DemoSeeder extends Seeder
{
    public const SANDI = 'rekaan-sikeu-2027';

    /** username => [nama, fungsi, urutan tim (0-2) atau null] */
    private const AKUN = [
        'demo.pelaksana' => ['Pelaksana Rekaan', [], 0],
        'demo.keuangan' => ['Keuangan Rekaan', ['keuangan'], 1],
        'demo.ketua' => ['Ketua Rekaan', ['ketua_tim'], 0],
        'demo.koordinator' => ['Koordinator Rekaan', ['koordinator'], null],
        'demo.admin' => ['Admin Rekaan', ['admin'], null],
    ];

    /** [urutan tim, kode rekening, nama, pagu] */
    private const REKENING = [
        [0, '510201010052', 'Belanja Makanan dan Minuman Rapat', 40_000_000],
        [0, '510201010024', 'Belanja Alat Tulis Kantor', 6_000_000],
        [0, '510204010001', 'Belanja Perjalanan Dinas Biasa', 75_000_000],
        [1, '510202010003', 'Honorarium Narasumber', 18_000_000],
        [2, '510201010026', 'Belanja Bahan Cetak', 9_000_000],
    ];

    public function run(): void
    {
        if (DB::connection()->getDatabaseName() !== 'sikeu_demo') {
            throw new RuntimeException('DemoSeeder hanya boleh dijalankan pada database sikeu_demo.');
        }

        (new JenisBelanjaSeeder)->run();
        $tim = Tim::orderBy('kode_sub')->pluck('id')->all();

        foreach (self::AKUN as $username => [$nama, $fungsi, $urut]) {
            $u = User::create(['username' => $username, 'nama' => $nama, 'password' => self::SANDI, 'harus_ganti' => false, 'tim_id' => $urut === null ? null : $tim[$urut]]);
            $u->aturFungsi($fungsi);
            // Data pegawai rekaan untuk mencoba perjalanan dinas.
            $u->update(['nip' => '00000000000000000'.$u->id % 10, 'pangkat' => 'Penata', 'golongan' => 'III/c', 'jabatan' => 'Jabatan Rekaan', 'tingkat' => $username === 'demo.pelaksana' ? 'C' : 'D']);
        }
        JenisBelanja::query()->update(['verifikator_id' => User::firstWhere('username', 'demo.keuangan')->id]);

        foreach (self::REKENING as [$urut, $kode, $nama, $pagu]) {
            Rekening::create(['tim_id' => $tim[$urut], 'tahun' => 2027, 'kode' => $kode, 'kode_rka' => Rekening::kodeRka($kode), 'nama' => $nama, 'pagu_murni' => $pagu, 'pagu' => $pagu]);
        }

        Penerima::create(['nama' => 'CV Rekaan Jaya', 'jenis' => 'penyedia']);
        Penerima::create(['nama' => 'Warung Rekaan', 'jenis' => 'perorangan']);

        $pejabat = fn (string $jabatan, string $nama) => ['jabatan' => $jabatan, 'nama' => $nama, 'nip' => '000000000000000000'];
        DB::table('pengaturan')->insert(['kunci' => 'kuitansi', 'nilai' => json_encode([
            'unit_nama' => 'Biro Rekaan', 'kedudukan' => 'Surabaya',
            'ppk' => $pejabat('Pejabat Pembuat Komitmen', 'Pejabat Rekaan'),
            'bendahara' => $pejabat('Bendahara Pengeluaran Pembantu', 'Bendahara Rekaan'),
        ])]);
    }
}
