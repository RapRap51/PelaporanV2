<?php

namespace App\Layanan;

use App\Models\JenisBelanja;
use App\Models\Rekening;

/** Jenis belanja menentukan verifikator dan daftar dokumen, jadi harus sesuai dengan rekeningnya. */
class CocokJenis
{
    public static function periksa(int|string $rekeningId, int|string $jenisId): void
    {
        $boleh = config('sikeu.jenis_per_rekening')[Rekening::whereKey($rekeningId)->value('kode')] ?? null;
        if ($boleh === null || in_array(JenisBelanja::whereKey($jenisId)->value('kode'), $boleh, true)) {
            return;
        }

        $nama = JenisBelanja::whereIn('kode', $boleh)->pluck('nama')->implode(', ');
        abort(422, "Jenis belanja tidak sesuai dengan rekening. Untuk rekening ini pilih: $nama.");
    }
}