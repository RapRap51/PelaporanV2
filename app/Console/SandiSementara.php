<?php

namespace App\Console;

use App\Models\User;
use Illuminate\Console\Command;

class SandiSementara extends Command
{
    protected $signature = 'sikeu:sandi-sementara {username}';

    protected $description = 'Membuat kata sandi sementara (untuk akun admin pertama)';

    public function handle(): int
    {
        $u = User::firstWhere('username', $this->argument('username'));
        if (! $u) {
            $this->error('Akun tidak ditemukan.');

            return self::FAILURE;
        }
        $this->line('Kata sandi sementara (tampil sekali): '.$u->buatSandiSementara());

        return self::SUCCESS;
    }
}