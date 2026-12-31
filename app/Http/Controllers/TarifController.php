<?php

namespace App\Http\Controllers;

use App\Layanan\Perjadin\Tarif;
use Illuminate\Http\Request;

class TarifController extends Controller
{
    public function show()
    {
        return response()->json(Tarif::ambil());
    }

    public function update(Request $request)
    {
        $uang = ['integer', 'min:0', 'max:1000000000'];
        $data = $request->validate([
            'bbm' => ['sometimes', 'array', 'max:30'],
            'bbm.*.jenis' => ['required', 'string', 'max:60'],
            'bbm.*.harga' => ['required', ...$uang],
            'harian' => ['sometimes', 'array:luar,dalam8,dalamLe8'],
            'harian.*' => ['required', ...$uang],
            'hotel' => ['sometimes', 'array:A,B,C,D'],
            'hotel.*' => ['required', ...$uang],
            'jarak' => ['sometimes', 'array', 'max:2000'],
            'jarak.*' => ['required', 'integer', 'min:0', 'max:5000'],
            'tol' => ['sometimes', 'array', 'max:500'],
            'tol.*.a' => ['required', 'string', 'max:60'],
            'tol.*.b' => ['required', 'string', 'max:60'],
            'tol.*.tarif' => ['required', ...$uang],
            'lumpsum_persen' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'km_per_liter' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json(Tarif::simpan($data));
    }
}
