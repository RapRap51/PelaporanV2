<?php

namespace App\Http\Controllers;

use App\Layanan\EksporCapaian;
use App\Layanan\ImporRak;
use App\Layanan\Rak;
use App\Models\Rekening;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class RakController extends Controller
{
    private const TAHUN = ['required', 'integer', 'min:2020', 'max:2100'];

    public function index(Request $request, Rak $rak)
    {
        $tahun = $request->validate(['tahun' => self::TAHUN])['tahun'];
        $rekening = Rekening::where('tahun', $tahun)->orderBy('tim_id')->orderBy('kode')->get();
        $ids = $rekening->pluck('id')->all();
        [$rencana, $pakai] = [$rak->rencana($ids), $rak->pemakaian($ids)];

        return $rekening->map(fn (Rekening $r) => $r->only('id', 'tim_id', 'kode', 'nama', 'pagu')
            + ['bulan' => $rencana[$r->id] ?? null] + $pakai[$r->id]);
    }

    public function update(Request $request, Rekening $rekening, Rak $rak)
    {
        $bulan = $request->validate([
            'bulan' => ['required', 'array', 'size:12'],
            'bulan.*' => ['required', 'integer', 'min:0', 'max:1000000000000000'],
        ])['bulan'];
        $bulan = array_map('intval', array_values($bulan));
        abort_if(array_sum($bulan) !== $rekening->pagu, 422, 'Jumlah 12 bulan harus sama dengan pagu (Rp'.number_format($rekening->pagu, 0, ',', '.').').');
        $rak->simpan($rekening->id, $bulan);

        return response()->noContent(200);
    }

    public function template(Request $request, ImporRak $impor)
    {
        $tahun = (int) $request->validate(['tahun' => self::TAHUN])['tahun'];
        $wb = $impor->buat($tahun);

        return response()->streamDownload(
            fn () => (new Xlsx($wb))->save('php://output'),
            "Template_Target_Anggaran_$tahun.xlsx",
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function capaian(Request $request, EksporCapaian $ekspor)
    {
        $data = $request->validate(['tahun' => self::TAHUN, 'tim_id' => ['nullable', 'integer']]);
        $wb = $ekspor->buat((int) $data['tahun'], isset($data['tim_id']) ? (int) $data['tim_id'] : null);

        return response()->streamDownload(
            fn () => (new Xlsx($wb))->save('php://output'),
            "Capaian_Target_Anggaran_{$data['tahun']}_".today()->format('Y-m-d').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function impor(Request $request, ImporRak $impor)
    {
        $data = $request->validate(['berkas' => ['required', 'file', 'max:2048'], 'tahun' => self::TAHUN, 'pratinjau' => ['sometimes', 'boolean']]);
        $pratinjau = $request->boolean('pratinjau');
        $hasil = $impor->proses($data['berkas']->getRealPath(), (int) $data['tahun'], ! $pratinjau);

        if (! $pratinjau && in_array('salah', array_column($hasil, 'status'), true)) {
            return response()->json(['message' => 'Ada baris yang salah, tidak ada yang disimpan.', 'baris' => $hasil], 422);
        }

        return response()->json($hasil);
    }
}
