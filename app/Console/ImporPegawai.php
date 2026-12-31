<?php

namespace App\Console;

use App\Models\Tim;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

class ImporPegawai extends Command
{
    protected $signature = 'sikeu:impor-pegawai {xlsx} {--ppkom= : username PPKom} {--admin= : username admin sistem}';

    protected $description = 'Membuat akun dari berkas data pegawai (tanpa kata sandi)';

    private const TANGGUNG_JAWAB = [
        'koordinator' => 'koordinator',
        'ketua tim' => 'ketua_tim',
        'pengelola keuangan' => 'keuangan',
    ];

    private const TIM = [
        'analisis capaian' => '4.01.08.1.02.0001',
        'pelaporan' => '4.01.08.1.02.0002',
        'kebijakan' => '4.01.08.1.02.0003',
    ];

    public function handle(): int
    {
        try {
            DB::transaction(function () {
                [$baru, $diperbarui] = $this->impor($this->argument('xlsx'));
                foreach (['ppkom', 'admin'] as $fungsi) {
                    if ($username = $this->option($fungsi)) {
                        $u = User::firstWhere('username', $username)
                            ?? throw new RuntimeException("Akun '$username' untuk --$fungsi tidak ditemukan.");
                        $u->beriFungsi($fungsi);
                    }
                }
                $this->info("Akun baru: $baru, diperbarui: $diperbarui.");
            });
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function impor(string $berkas): array
    {
        is_file($berkas) || throw new RuntimeException('Berkas tidak ditemukan.');
        $baris = IOFactory::load($berkas)->getActiveSheet()->toArray('', false, false);

        $kolom = null;
        $baru = $diperbarui = 0;
        $tim = Tim::pluck('id', 'kode_sub');

        foreach ($baris as $nomor => $isi) {
            $isi = array_map(fn ($v) => trim((string) $v), $isi);

            if ($kolom === null) {
                $judul = array_flip(array_map(fn ($v) => Str::upper($v), $isi));
                if (isset($judul['NAMA'], $judul['NIP'], $judul['TANGGUNGJAWAB'])) {
                    $kolom = $judul;
                }

                continue;
            }

            $nama = $isi[$kolom['NAMA']];
            if ($nama === '') {
                continue;
            }

            $nip = preg_replace('/\s+/', ' ', $isi[$kolom['NIP']]) ?: null;
            $namaTim = Str::lower($isi[$kolom['SUB-SUBSTANSI / TIM KERJA'] ?? -1] ?? '');
            $kodeSub = null;
            foreach (self::TIM as $kunci => $kode) {
                if (str_contains($namaTim, $kunci)) {
                    $kodeSub = $kode;
                    break;
                }
            }
            if ($namaTim !== '' && $kodeSub === null) {
                throw new RuntimeException('Tim kerja tidak dikenal pada baris '.($nomor + 1).'.');
            }

            $u = ($nip ? User::firstWhere('nip', $nip) : null)
                ?? User::where('nama', $nama)->first();
            $data = ['nama' => $nama, 'nip' => $nip, 'tim_id' => $kodeSub ? $tim[$kodeSub] : null];

            if ($u) {
                $u->update($data);
                $diperbarui++;
            } else {
                $u = User::create($data + ['username' => $this->username($nama)]);
                $baru++;
            }

            $fungsi = ['pelaksana'];
            $tanggung = Str::lower($isi[$kolom['TANGGUNGJAWAB']]);
            foreach (self::TANGGUNG_JAWAB as $kunci => $f) {
                if (str_contains($tanggung, $kunci)) {
                    $fungsi[] = $f;
                }
            }
            $u->beriFungsi(...$fungsi);
        }

        $kolom !== null || throw new RuntimeException('Baris judul (NAMA, NIP, TANGGUNGJAWAB) tidak ditemukan.');

        return [$baru, $diperbarui];
    }

    /** Dua kata pertama nama tanpa gelar, huruf kecil, dipisah titik. */
    private function username(string $nama): string
    {
        $tanpaGelar = preg_replace('/^(?:(?:dr|drs|dra|ir|h|hj|r|rr|prof)\.\s*)+/i', '', trim(explode(',', $nama)[0]));
        $kata = preg_split('/\s+/', trim(preg_replace('/[^a-z ]/', '', Str::lower($tanpaGelar))), -1, PREG_SPLIT_NO_EMPTY);
        $kata !== [] || throw new RuntimeException('Ada nama yang tidak bisa dijadikan nama pengguna.');
        $dasar = implode('.', array_slice($kata, 0, 2));

        $username = $dasar;
        for ($i = 2; User::where('username', $username)->exists(); $i++) {
            $username = $dasar.$i;
        }

        return $username;
    }
}