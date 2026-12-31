<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Spj extends Model
{
    protected $table = 'spj';

    /** Status, pemilik, dan penanda waktu sengaja tidak ada di sini: hanya server yang menetapkannya. */
    protected $fillable = [
        'kegiatan_id', 'rekening_id', 'jenis_belanja_id', 'penerima_id', 'uraian', 'rincian',
        'nominal', 'bayar', 'metode', 'epurch', 'tgl_lunas',
    ];

    protected function casts(): array
    {
        return [
            'diunduh_at' => 'datetime',
            'kegiatan_id' => 'integer', 'rekening_id' => 'integer', 'jenis_belanja_id' => 'integer',
            'pemilik_id' => 'integer', 'penerima_id' => 'integer', 'nominal' => 'integer',
            'epurch' => 'boolean', 'rincian' => 'array', 'komponen' => 'array', 'tgl_lunas' => 'date:Y-m-d', 'dikirim_at' => 'datetime',
        ];
    }

    public function kegiatan()
    {
        return $this->belongsTo(Kegiatan::class);
    }

    public function rekening()
    {
        return $this->belongsTo(Rekening::class);
    }

    public function jenisBelanja()
    {
        return $this->belongsTo(JenisBelanja::class);
    }

    public function pemilik()
    {
        return $this->belongsTo(User::class, 'pemilik_id');
    }

    public function penerima()
    {
        return $this->belongsTo(Penerima::class);
    }

    public function catat(User $u, string $aksi, string $catatan = '', ?array $perubahan = null): void
    {
        DB::table('riwayat')->insert([
            'spj_id' => $this->id, 'user_id' => $u->id, 'aksi' => $aksi, 'catatan' => $catatan,
            'perubahan' => $perubahan ? json_encode($perubahan) : null,
        ]);
    }
}