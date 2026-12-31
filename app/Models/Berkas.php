<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Berkas extends Model
{
    use HasUuids;

    protected $table = 'berkas';

    protected $fillable = ['user_id', 'nama', 'mime', 'ukuran', 'path'];
}