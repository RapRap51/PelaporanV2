<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tim extends Model
{
    protected $table = 'tim';

    public $timestamps = false;

    protected $fillable = ['kode_sub', 'nama_sub', 'nama_tim'];
}