<?php

namespace App\Http\Controllers;

use App\Layanan\AlurSpj;
use App\Layanan\DraftBku;
use App\Layanan\EksporBku;
use App\Models\Spj;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DraftBkuController extends Controller
{
    public function __construct(private DraftBku $draft) {}

    public function index(Request $request, AlurSpj $alur)
    {
        [$tahun, $bulan] = $this->periode($request);

        $u = $request->user();

        $baris = $this->draft->baris($tahun, $bulan);
        $unduhan = $this->draft->unduhan($baris);

        return $baris->map(fn (Spj $s) => $unduhan[$s->id] + $s->toArray() + ['aksi' => $alur->aksiTersedia($s, $u)]);
    }

    public function kirim(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:1000'],
            'ids.*' => ['integer', 'distinct'],
        ]);

        return response()->json(['terkirim' => $this->draft->kirim($data['ids'], $request->user())]);
    }

    public function unduh(Request $request, EksporBku $ekspor)
    {
        [$tahun, $bulan] = $this->periode($request);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:1000'],
            'ids.*' => ['integer', 'distinct'],
            'ulang' => ['sometimes', 'boolean'],
        ]);
        $this->draft->tandaiUnduh($data['ids'], $tahun, $request->user(), $request->boolean('ulang'));
        $wb = $ekspor->buat($tahun, $bulan, $data['ids']);

        return response()->streamDownload(
            fn () => (new Xlsx($wb))->save('php://output'),
            "BKU TAHUN $tahun".($bulan ? " bulan $bulan" : '').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    protected function periode(Request $request): array
    {
        $data = $request->validate([
            'tahun' => ['required', 'integer', 'min:2020', 'max:2100'],
            'bulan' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        return [(int) $data['tahun'], isset($data['bulan']) ? (int) $data['bulan'] : null];
    }
}