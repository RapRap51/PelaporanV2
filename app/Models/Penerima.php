<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Penerima extends Model
{
    protected $table = 'penerima';

    protected $fillable = ['nama', 'jenis', 'nip', 'nik', 'npwp', 'bank', 'no_rekening', 'jabatan', 'instansi', 'pangkat', 'telp', 'nama_rekening', 'cabang', 'nama_kontak'];
}