<?php

namespace App\Console;

use App\Layanan\Anggaran\ImporSipd;
use Illuminate\Console\Command;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ImporAnggaran extends Command
{
    protected $signature = 'sikeu:impor-anggaran {berkas} {tahun}';

    protected $description = 'Pengisian awal pagu murni dari rekap SIPD';

    public function handle(ImporSipd $sipd): int
    {
        $tahun = (int) $this->argument('tahun');
        try {
            $hasil = $sipd->proses($this->argument('berkas'), $tahun, 'murni', "Isian awal $tahun", null, true);
        } catch (HttpException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $salah = array_filter($hasil, fn ($h) => $h['status'] === 'salah');
        foreach ($salah as $h) {
            $this->error("Baris {$h['baris']}: {$h['pesan']}");
        }
        if ($salah) {
            $this->error('Tidak ada yang disimpan.');

            return self::FAILURE;
        }
        $this->info(count($hasil).' rekening diproses.');

        return self::SUCCESS;
    }
}