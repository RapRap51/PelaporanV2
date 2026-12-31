<?php

namespace App\Http\Controllers;

use App\Layanan\ImporBku;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ImporBkuController extends Controller
{
    public function index(Request $request)
    {
        $tahun = (int) $request->validate(['tahun' => ['required', 'integer', 'min:2000', 'max:2100']])['tahun'];

        return DB::table('bku_arsip')->where('tahun', $tahun)->orderBy('baris')->get(['baris', 'data'])
            ->map(fn ($b) => ['baris' => $b->baris, 'data' => json_decode($b->data, true)]);
    }

    public function store(Request $request, ImporBku $impor)
    {
        $data = $request->validate(['berkas' => ['required', 'file', 'max:2048']]);

        return response()->json($impor->impor($data['berkas']->getRealPath()), 201);
    }
}