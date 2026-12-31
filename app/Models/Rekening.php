<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Rekening extends Model
{
    protected $table = 'rekening';

    protected $fillable = ['tim_id', 'tahun', 'kode', 'kode_rka', 'nama', 'pagu_murni', 'pagu'];

    protected function casts(): array
    {
        return ['tim_id' => 'integer', 'tahun' => 'integer', 'pagu_murni' => 'integer', 'pagu' => 'integer'];
    }

    public function tim()
    {
        return $this->belongsTo(Tim::class);
    }

    /**
     * Mengubah kode RKA bertitik atau 12 angka menjadi kode 12 angka; null bila tidak sah.
     * 5.1.02.04.001.00001 menjadi 510204010001.
     */
    public static function kode12(string $kode): ?string
    {
        $kode = trim($kode);
        if (preg_match('/^\d{12}$/', $kode)) {
            return $kode;
        }
        if (preg_match('/^(\d)\.(\d)\.(\d{2})\.(\d{2})\.0(\d{2})\.0(\d{4})$/', $kode, $m)) {
            return implode('', array_slice($m, 1));
        }

        return null;
    }

    public static function kodeRka(string $kode12): string
    {
        return preg_replace('/^(\d)(\d)(\d\d)(\d\d)(\d\d)(\d{4})$/', '$1.$2.$3.$4.0$5.0$6', $kode12);
    }
}