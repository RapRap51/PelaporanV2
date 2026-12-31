<?php

namespace App\Models;

use App\Layanan\Perjadin\Hitung;
use Illuminate\Database\Eloquent\Model;

/** Rencana dan realisasi satu perjalanan dinas. Semua isian ditetapkan server. */
class Perjadin extends Model
{
    protected $table = 'perjadin';

    protected function casts(): array
    {
        return [
            'kegiatan_id' => 'integer', 'pembuat_id' => 'integer', 'rekening_id' => 'integer', 'jarak_km' => 'integer',
            'lebih_8_jam' => 'boolean', 'bbm_harga' => 'integer', 'tol' => 'integer', 'tarif' => 'array',
            'tgl_berangkat' => 'date:Y-m-d', 'tgl_kembali' => 'date:Y-m-d', 'tgl_spt' => 'date:Y-m-d',
        ];
    }

    public function peserta()
    {
        return $this->hasMany(PerjadinPeserta::class)->orderBy('urut');
    }

    public function kegiatan()
    {
        return $this->belongsTo(Kegiatan::class);
    }

    public function hitung(): array
    {
        return Hitung::hitung(
            $this->attributesToArray(),
            $this->peserta->map(fn (PerjadinPeserta $o) => ['nyata' => $o->nyata ?? []] + $o->attributesToArray())->all(),
            $this->tarif,
        );
    }
}
