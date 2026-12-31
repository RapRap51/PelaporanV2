<?php

namespace App\Http\Controllers;

use App\Layanan\AlurSpj;
use App\Layanan\Anggaran;
use App\Models\Rekening;
use App\Models\Spj;
use Illuminate\Http\Request;

class DasborController extends Controller
{
    public function __invoke(Request $request, Anggaran $anggaran)
    {
        $tahun = (int) $request->validate(['tahun' => ['required', 'integer', 'min:2020', 'max:2100']])['tahun'];
        $rekening = Rekening::where('tahun', $tahun)->orderBy('tim_id')->orderBy('kode')->get();
        $ids = $rekening->pluck('id')->all();
        $angka = $anggaran->ringkasBanyak($ids);
        $perTim = $anggaran->perTim($ids);

        return response()->json([
            'rekening' => $rekening->map(fn (Rekening $r) => $r->only('id', 'tim_id', 'kode', 'kode_rka', 'nama', 'pagu_murni') + $angka[$r->id] + [
                'per_tim' => collect($perTim[$r->id] ?? [])->map(fn ($v, $timId) => ['tim_id' => $timId] + $v)->values(),
            ]),
            'tertahan' => Spj::with('pemilik', 'jenisBelanja.verifikator', 'kegiatan')
                ->whereRelation('kegiatan', 'tahun', $tahun)->whereNotIn('status', ['selesai', 'batal'])->orderBy('id')->get()
                ->map(fn (Spj $s) => [
                    'id' => $s->id, 'uraian' => $s->uraian, 'nominal' => $s->nominal, 'status' => $s->status,
                    'kegiatan' => $s->kegiatan->judul, 'mendesak' => $s->kegiatan->mendesak,
                    'menunggu' => AlurSpj::menunggu($s), 'posisi_berkas' => $s->posisi_berkas,
                ]),
        ]);
    }
}