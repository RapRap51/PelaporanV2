<?php

namespace App\Http\Controllers;

use App\Models\Tim;

class TimController extends Controller
{
    public function __invoke()
    {
        return Tim::orderBy('kode_sub')->get();
    }
}