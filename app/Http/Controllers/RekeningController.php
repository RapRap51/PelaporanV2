<?php

namespace App\Http\Controllers;

use App\Layanan\Anggaran;
use App\Layanan\Anggaran\ImporSipd;
use App\Layanan\Anggaran\UbahPagu;
use App\Models\Rekening;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class RekeningController extends Controller
{
    public function __construct(private UbahPagu $ubah) {}

    public function index(Request $request)
    {
        $data = $request->validate(['tahun' => ['required', 'integer', 'min:2020', 'max:2100']]);

        return Rekening::where('tahun', $data['tahun'])->orderBy('tim_id')->orderBy('kode')->get()
            ->map(fn (Rekening $r) => $r->toArray() + ['jenis_boleh' => config('sikeu.jenis_per_rekening')[$r->kode] ?? null,
                /* Kelompok 5.1.02.04 adalah Belanja Perjalanan Dinas. */
                'perjalanan' => str_starts_with($r->kode, '510204')]);
    }


    public function template(Request $request, ImporSipd $sipd)
    {
        $tahun = (int) $request->validate(['tahun' => ['required', 'integer', 'min:2020', 'max:2100']])['tahun'];
        $wb = $sipd->buat($tahun);

        return response()->streamDownload(
            fn () => (new Xlsx($wb))->save('php://output'),
            "Template_Anggaran_$tahun.xlsx",
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function impor(Request $request, ImporSipd $sipd)
    {
        $data = $request->validate([
            'berkas' => ['required', 'file', 'max:2048'],
            'tahun' => ['required', 'integer', 'min:2020', 'max:2100'],
            'jenis' => ['required', 'in:murni,perubahan'],
            'dasar' => ['required', 'string', 'max:255'],
            'pratinjau' => ['sometimes', 'boolean'],
        ]);
        $pratinjau = $request->boolean('pratinjau');

        $hasil = $sipd->proses(
            $data['berkas']->getRealPath(), (int) $data['tahun'], $data['jenis'], $data['dasar'], $request->user(), ! $pratinjau,
        );

        if (! $pratinjau && in_array('salah', array_column($hasil, 'status'), true)) {
            return response()->json(['message' => 'Ada baris yang salah, tidak ada yang disimpan.', 'baris' => $hasil], 422);
        }

        return response()->json($hasil);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->aturanPagu() + [
            'tim_id' => ['required', 'integer', 'exists:tim,id'],
            'tahun' => ['required', 'integer', 'min:2020', 'max:2100'],
            'kode_rka' => ['required', 'string', 'max:30'],
            'nama' => ['required', 'string', 'max:255'],
        ]);
        $kode = Rekening::kode12($data['kode_rka']);
        abort_if($kode === null, 422, 'Kode rekening tidak sah.');

        $id = DB::transaction(function () use ($data, $kode, $request) {
            $baris = ['tim_id' => (int) $data['tim_id'], 'tahun' => (int) $data['tahun'], 'kode' => $kode, 'nama' => $data['nama'], 'pagu' => (int) $data['pagu']];
            abort_if(
                Rekening::where(['tim_id' => $baris['tim_id'], 'tahun' => $baris['tahun'], 'kode' => $kode])->exists(),
                422, 'Rekening itu sudah ada pada sub kegiatan dan tahun tersebut.',
            );

            return $this->ubah->terapkan([$baris], 'perubahan', 'manual', $request->user(), $data['dasar'], $data['berkas_id'] ?? null)[0]['rekening_id'];
        });

        return response()->json($this->denganPeringatan(Rekening::find($id)), 201);
    }

    public function update(Request $request, Rekening $rekening)
    {
        $data = $request->validate($this->aturanPagu());

        $this->ubah->terapkan(
            [['tim_id' => $rekening->tim_id, 'tahun' => $rekening->tahun, 'kode' => $rekening->kode, 'nama' => $rekening->nama, 'pagu' => (int) $data['pagu']]],
            'perubahan', 'manual', $request->user(), $data['dasar'], $data['berkas_id'] ?? null,
        );

        return response()->json($this->denganPeringatan($rekening->refresh()));
    }

    public function riwayat(Rekening $rekening)
    {
        return DB::table('anggaran_riwayat')->where('rekening_id', $rekening->id)->orderBy('id')->get();
    }

    private function denganPeringatan(Rekening $r): array
    {
        $sisa = app(Anggaran::class)->ringkas($r->id)['sisa_tersedia'];

        return $r->toArray() + ($sisa < 0
            ? ['peringatan' => 'Pagu di bawah pemakaian: sisa tersedia minus Rp'.number_format(-$sisa, 0, ',', '.').'.']
            : []);
    }

    private function aturanPagu(): array
    {
        return [
            'pagu' => ['required', 'integer', 'min:0', 'max:1000000000000000'],
            'dasar' => ['required', 'string', 'max:255'],
            'berkas_id' => ['nullable', 'uuid', 'exists:berkas,id'],
        ];
    }
}