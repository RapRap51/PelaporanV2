<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JenisBelanja extends Model
{
    protected $table = 'jenis_belanja';

    public $timestamps = false;

    protected $fillable = ['kode', 'nama', 'grup', 'verifikator_id', 'templat_uraian'];

    protected function casts(): array
    {
        return ['verifikator_id' => 'integer'];
    }

    public function verifikator()
    {
        return $this->belongsTo(User::class, 'verifikator_id');
    }

    /** Verifikator yang masih aktif dan masih berfungsi sebagai pengelola keuangan. */
    public function verifikatorAktif(): ?User
    {
        $u = $this->verifikator_id ? User::find($this->verifikator_id) : null;

        return $u && $u->aktif && $u->punya('keuangan') ? $u : null;
    }
}