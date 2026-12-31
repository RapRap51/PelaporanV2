<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PerjadinPeserta extends Model
{
    protected $table = 'perjadin_peserta';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'perjadin_id' => 'integer', 'user_id' => 'integer', 'urut' => 'integer', 'menginap' => 'boolean',
            'hotel_harga' => 'integer', 'transport' => 'integer', 'nyata' => 'array', 'spj_id' => 'integer',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function spj()
    {
        return $this->belongsTo(Spj::class);
    }
}
