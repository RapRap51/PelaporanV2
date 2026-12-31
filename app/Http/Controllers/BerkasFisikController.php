<?php

namespace App\Http\Controllers;

use App\Layanan\AlurSpj;
use App\Models\Spj;
use Illuminate\Http\Request;

class BerkasFisikController extends Controller
{
    public function __invoke(Request $request, Spj $spj, AlurSpj $alur)
    {
        $data = $request->validate(['posisi' => ['required', 'in:pelaksana,keuangan,ketua_tim']]);

        return response()->json($alur->terimaBerkas($spj, $data['posisi'], $request->user()));
    }
}