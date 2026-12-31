<?php

namespace App\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImporDataPerjadin extends Command
{
    protected $signature = 'sikeu:impor-data-perjadin {seed : app/seed.php dari sistem lama}';

    protected $description = 'Mengisi pangkat, jabatan, dan tingkat biaya akun yang NIP-nya cocok';

    public function handle(): int
    {
        $pegawai = $this->baca($this->argument('seed'));
        if ($pegawai === null) {
            $this->error('Berkas tidak ditemukan atau tidak memuat data pegawai.');

            return self::FAILURE;
        }

        $angka = fn (?string $s) => preg_replace('/\D/', '', (string) $s);
        $akun = User::whereNotNull('nip')->get()->keyBy(fn (User $u) => $angka($u->nip));
        $teks = fn ($v, int $n) => in_array($v, [null, '', '-'], true) ? null : mb_substr((string) $v, 0, $n);

        $cocok = $tidak = 0;
        DB::transaction(function () use ($pegawai, $akun, $angka, $teks, &$cocok, &$tidak) {
            foreach ($pegawai as $p) {
                $nip = $angka($p['nip'] ?? '');
                $u = $nip === '' ? null : $akun->get($nip);
                if (! $u) {
                    $tidak++;

                    continue;
                }
                $u->forceFill([
                    'pangkat' => $teks($p['pangkat'] ?? null, 60),
                    'golongan' => $teks($p['gol'] ?? null, 10),
                    'jabatan' => $teks($p['jabatan'] ?? null, 160),
                    'tingkat' => in_array($p['tingkat'] ?? null, ['A', 'B', 'C', 'D'], true) ? $p['tingkat'] : null,
                ])->save();
                $cocok++;
            }
        });

        $this->info("Cocok: $cocok, tidak cocok: $tidak.");

        return self::SUCCESS;
    }

    /** Berkas lama menyimpan datanya sebagai satu baris JSON; berkasnya dibaca, tidak dijalankan. */
    private function baca(string $berkas): ?array
    {
        if (! is_file($berkas)) {
            return null;
        }
        foreach (file($berkas) as $baris) {
            if (str_contains($baris, '"perjadin"')) {
                $awal = strpos($baris, '{');
                $data = json_decode(substr($baris, $awal, strrpos($baris, '}') - $awal + 1), true);

                return $data['perjadin']['pegawai'] ?? null;
            }
        }

        return null;
    }
}
