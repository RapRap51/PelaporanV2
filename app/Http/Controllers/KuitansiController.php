<?php

namespace App\Http\Controllers;

use App\Layanan\EksporBku;
use App\Layanan\Terbilang;
use App\Models\Spj;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class KuitansiController extends Controller
{
    public function show(Spj $spj)
    {
        $spj->load('kegiatan', 'rekening.tim', 'penerima');

        return response()->json([
            'tahun' => $spj->kegiatan->tahun,
            'kode_serapan' => EksporBku::kodeSerapan($spj),
            'nominal' => $spj->nominal,
            'terbilang' => ucfirst(Terbilang::dari($spj->nominal)).' rupiah',
            'untuk' => EksporBku::untukKuitansi($spj),
            'penerima' => ['nama' => $spj->penerima_nama ?? $spj->penerima?->nama, 'nip' => $spj->penerima?->nip],
            'tgl_lunas' => $spj->tgl_lunas?->format('Y-m-d'),
            'pejabat' => $this->tersimpan(),
            'draf' => $spj->status !== 'selesai',
        ]);
    }

    public function pejabat()
    {
        return response()->json($this->tersimpan() ?? ['unit_nama' => null, 'kedudukan' => null, 'ppk' => null, 'bendahara' => null, 'pemberi' => null]);
    }

    public function simpanPejabat(Request $request)
    {
        $teks = ['nullable', 'string', 'max:160'];
        $aturan = ['unit_nama' => $teks, 'kedudukan' => $teks];
        foreach (['ppk', 'bendahara'] as $siapa) {
            $aturan += [
                $siapa => ['required', 'array:jabatan,nama,nip'],
                "$siapa.jabatan" => $teks, "$siapa.nama" => $teks, "$siapa.nip" => ['nullable', 'string', 'max:30'],
            ];
        }
        /* Pemberi tugas menandatangani surat tugas; boleh menyusul. */
        $aturan += [
            'pemberi' => ['sometimes', 'array:jabatan,nama,nip'],
            'pemberi.jabatan' => $teks, 'pemberi.nama' => $teks, 'pemberi.nip' => ['nullable', 'string', 'max:30'],
        ];
        $data = $request->validate($aturan);
        DB::table('pengaturan')->updateOrInsert(['kunci' => 'kuitansi'], ['nilai' => json_encode($data)]);

        return response()->json($data);
    }

    private function tersimpan(): ?array
    {
        $nilai = DB::table('pengaturan')->where('kunci', 'kuitansi')->value('nilai');

        return $nilai ? json_decode($nilai, true) : null;
    }
}
