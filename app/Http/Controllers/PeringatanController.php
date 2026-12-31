<?php

namespace App\Http\Controllers;

use App\Layanan\Peringatan;
use Illuminate\Http\Request;

class PeringatanController extends Controller
{
    public function __construct(private Peringatan $peringatan) {}

    public function __invoke(Request $request)
    {
        return response()->json($this->peringatan->untuk($request->user(), $this->tahun($request)));
    }

    public function pegawai(Request $request)
    {
        return response()->json($this->peringatan->pegawai($request->user(), $this->tahun($request)));
    }

    private function tahun(Request $request): int
    {
        return (int) $request->validate(['tahun' => ['required', 'integer', 'min:2020', 'max:2100']])['tahun'];
    }
}
