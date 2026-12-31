<?php

namespace App\Http\Controllers;

use App\Layanan\DaftarKegiatan;
use App\Models\Kegiatan;
use Illuminate\Http\Request;

class KegiatanController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['tahun' => ['required', 'integer', 'min:2020', 'max:2100']]);

        $u = $request->user();

        return Kegiatan::with('estimasi', 'pembuat:id,nama')
            ->withCount(['spj as jumlah_spj' => fn ($q) => $q->where('status', '!=', 'batal')])
            ->withSum(['spj as total_spj' => fn ($q) => $q->where('status', '!=', 'batal')], 'nominal')
            ->where('tahun', $data['tahun'])->orderBy('tgl_mulai')->orderBy('id')->get()
            ->map(fn (Kegiatan $k) => ['total_spj' => (int) $k->total_spj] + $k->toArray() + [
                'status' => $k->status(),
                'bisa_tutup' => $k->ditutup_at === null && $u->can('tutup', $k),
            ]);
    }

    public function show(Request $request, Kegiatan $kegiatan)
    {
        return $kegiatan->load('estimasi')->toArray()
            + ['bisa_tutup' => $kegiatan->ditutup_at === null && $request->user()->can('tutup', $kegiatan)];
    }

    public function store(Request $request, DaftarKegiatan $daftar)
    {
        $data = $request->validate([
            'jenis' => ['required', 'in:perjadin,rapat,pengadaan,rutin'],
            'judul' => ['required', 'string', 'max:255'],
            'tgl_mulai' => ['required', 'date_format:Y-m-d'],
            'tgl_selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:tgl_mulai'],
            'mendesak' => ['sometimes', 'boolean'],
            'alasan' => ['nullable', 'string', 'max:1000'],
            'dasar_berkas_id' => ['nullable', 'uuid', 'exists:berkas,id'],
            'tim_id' => ['nullable', 'integer', 'exists:tim,id'],
            'estimasi' => ['required', 'array', 'min:1', 'max:50'],
            'estimasi.*' => ['required', 'array', 'size:2'],
            'estimasi.*.0' => ['required', 'integer', 'distinct'],
            'estimasi.*.1' => ['required', 'integer', 'min:1', 'max:1000000000000000'],
        ]);

        return response()->json($daftar->buat($request->user(), $data)->load('estimasi'), 201);
    }

    public function tutup(Request $request, Kegiatan $kegiatan)
    {
        abort_unless($request->user()->can('tutup', $kegiatan), 403, 'Hanya pembuat kegiatan atau Ketua Timnya yang boleh menutup.');
        abort_if($kegiatan->ditutup_at !== null, 422, 'Kegiatan sudah ditutup.');
        $kegiatan->forceFill(['ditutup_at' => now()])->save();

        return response()->json($kegiatan);
    }
}