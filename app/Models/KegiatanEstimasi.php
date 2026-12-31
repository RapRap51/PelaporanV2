<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KegiatanEstimasi extends Model
{
    protected $table = 'kegiatan_estimasi';

    public $timestamps = false;

    protected $fillable = ['rekening_id', 'estimasi'];

    protected function casts(): array
    {
        return ['rekening_id' => 'integer', 'estimasi' => 'integer'];
    }
}