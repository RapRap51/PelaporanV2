<?php

namespace App\Http\Controllers;

use App\Layanan\ImporPenerima;
use App\Models\Penerima;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class PenerimaController extends Controller
{
    public function index()
    {
        return Penerima::orderBy('nama')->get();
    }

    public function template(Request $request, ImporPenerima $impor)
    {
        $kategori = $request->validate(['kategori' => ['required', 'in:orang,perusahaan']])['kategori'];
        $wb = $impor->buat($kategori);

        return response()->streamDownload(
            fn () => (new Xlsx($wb))->save('php://output'),
            'Template_Penerima_'.($kategori === 'orang' ? 'Perorangan' : 'Perusahaan').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function impor(Request $request, ImporPenerima $impor)
    {
        $data = $request->validate([
            'berkas' => ['required', 'file', 'max:2048'],
            'kategori' => ['required', 'in:orang,perusahaan'],
            'pratinjau' => ['sometimes', 'boolean'],
        ]);

        return response()->json($impor->proses($data['berkas']->getRealPath(), $data['kategori'], ! $request->boolean('pratinjau')));
    }

    public function store(Request $request)
    {
        return response()->json(Penerima::create($request->validate($this->aturan())), 201);
    }

    public function update(Request $request, Penerima $penerima)
    {
        $penerima->update($request->validate($this->aturan()));

        return response()->json($penerima);
    }

    public function destroy(Penerima $penerima)
    {
        try {
            DB::transaction(fn () => $penerima->delete());
        } catch (QueryException $e) {
            abort_if($e->getCode() === '23503', 422, 'Penerima sudah dipakai pada SPJ.');
            throw $e;
        }

        return response()->json(['ok' => true]);
    }

    private function aturan(): array
    {
        $teks = fn (int $n) => ['nullable', 'string', "max:$n"];

        return [
            'nama' => ['required', 'string', 'max:160'],
            'jenis' => ['required', 'in:pegawai,perorangan,penyedia'],
            'nip' => $teks(30), 'nik' => $teks(30), 'npwp' => $teks(30), 'bank' => $teks(60), 'no_rekening' => $teks(40),
            'jabatan' => $teks(160), 'instansi' => $teks(160), 'pangkat' => $teks(60), 'telp' => $teks(30), 'nama_rekening' => $teks(160), 'cabang' => $teks(80), 'nama_kontak' => $teks(160),
        ];
    }
}