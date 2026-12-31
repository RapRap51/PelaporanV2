<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Kegiatan extends Model
{
    protected $table = 'kegiatan';

    protected $fillable = ['judul', 'jenis', 'tgl_mulai', 'tgl_selesai', 'mendesak', 'alasan', 'dasar_berkas_id'];

    protected function casts(): array
    {
        return [
            'tim_id' => 'integer', 'pembuat_id' => 'integer', 'tahun' => 'integer', 'mendesak' => 'boolean',
            'tgl_mulai' => 'date:Y-m-d', 'tgl_selesai' => 'date:Y-m-d', 'ditutup_at' => 'datetime',
        ];
    }

    /** direncanakan: belum mulai dan belum ada SPJ; selesai: sudah ditutup. Perlu jumlah_spj dari withCount. */
    public function status(): string
    {
        if ($this->ditutup_at !== null) {
            return 'selesai';
        }

        return $this->jumlah_spj > 0 || $this->tgl_mulai->lte(today()) ? 'berjalan' : 'direncanakan';
    }

    public function pembuat()
    {
        return $this->belongsTo(User::class, 'pembuat_id');
    }

    public function spj()
    {
        return $this->hasMany(Spj::class);
    }

    public function estimasi()
    {
        return $this->hasMany(KegiatanEstimasi::class);
    }
}