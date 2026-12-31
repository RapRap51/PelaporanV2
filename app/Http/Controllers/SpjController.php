<?php

namespace App\Http\Controllers;

use App\Layanan\AlurSpj;
use App\Layanan\DrafSpj;
use App\Models\Checklist;
use App\Models\Spj;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SpjController extends Controller
{
    public function __construct(private DrafSpj $draf, private AlurSpj $alur) {}

    public function index(Request $request)
    {
        $data = $request->validate([
            'status' => ['sometimes', 'string', 'max:20'],
            'tahun' => ['sometimes', 'integer', 'min:2020', 'max:2100'],
            'kegiatan' => ['sometimes', 'integer', 'min:1'],
            'tugas' => ['sometimes', 'boolean'],
        ]);

        $daftar = Spj::with('penerima', 'jenisBelanja', 'kegiatan', 'pemilik:id,nama')
            ->when($data['kegiatan'] ?? null, fn ($q, $id) => $q->where('kegiatan_id', $id))
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($data['tahun'] ?? null, fn ($q, $tahun) => $q->whereRelation('kegiatan', 'tahun', $tahun))
            ->orderByDesc('id')->get();

        return $request->boolean('tugas') ? $daftar->filter(fn (Spj $s) => $this->menunggu($s, $request->user()))->values() : $daftar;
    }

    /** Apakah SPJ ini menunggu tindakan akun tersebut. */
    private function menunggu(Spj $spj, User $u): bool
    {
        if ($spj->status === 'draft_bku') {
            return $u->punya('keuangan');
        }

        return (bool) array_intersect($this->alur->aksiTersedia($spj, $u), ['ajukan', 'verifikasi', 'validasi', 'selesai']);
    }

    public function show(Request $request, Spj $spj)
    {
        $isi = DB::table('spj_dokumen')->where('spj_id', $spj->id)->get()->keyBy('checklist_id');

        $u = $request->user();

        return response()->json($spj->load('kegiatan', 'rekening', 'jenisBelanja', 'penerima', 'pemilik:id,nama')->toArray() + [
            'perjadin_id' => DB::table('perjadin_peserta')->where('spj_id', $spj->id)->value('perjadin_id'),
            'aksi' => $this->alur->aksiTersedia($spj, $u),
            'bisa_ubah' => $u->can('update', $spj),
            'bisa_terima' => $this->alur->bisaTerima($spj, $u),
            'dokumen' => Checklist::untuk($spj)->map(fn (Checklist $c) => [
                'checklist_id' => $c->id, 'kode' => $c->kode,
                'nama' => $c->nama,
                'berkas_id' => $isi[$c->id]->berkas_id ?? null,
                'fisik' => (bool) ($isi[$c->id]->fisik ?? false),
                'tidak_berlaku' => (bool) ($isi[$c->id]->tidak_berlaku ?? false),
                'alasan' => $isi[$c->id]->catatan ?? '',
            ]),
            'riwayat' => DB::table('riwayat')->join('users', 'users.id', '=', 'riwayat.user_id')->where('spj_id', $spj->id)
                ->orderBy('riwayat.id')->get(['users.nama', 'aksi', 'catatan', 'perubahan', 'riwayat.created_at']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->aturan(baru: true));

        return response()->json($this->draf->buat($request->user(), $data), 201);
    }

    public function update(Request $request, Spj $spj)
    {
        abort_unless($request->user()->can('update', $spj), 403, 'SPJ hanya bisa diubah pemiliknya saat Draf atau Dikembalikan.');
        $data = $request->validate($this->aturan(baru: false));
        abort_if(
            $spj->komponen !== null && array_intersect_key($data, array_flip(['nominal', 'rekening_id', 'jenis_belanja_id', 'penerima_id', 'rincian'])) !== [],
            422, 'SPJ ini berasal dari perjalanan dinas. Ubah lewat rencana perjalanannya.',
        );

        return response()->json($this->draf->ubah($request->user(), $spj, $data));
    }

    /** Dokumen satu perjalanan yang sama untuk semua pesertanya. */
    private const DOKUMEN_BERSAMA = ['spt', 'undangan', 'nd', 'laporan', 'dok_kegiatan'];

    public function dokumen(Request $request, Spj $spj, Checklist $checklist)
    {
        abort_unless($request->user()->can('update', $spj), 403, 'Dokumen SPJ ini sudah terkunci.');
        $tidakBerlaku = $request->boolean('tidak_berlaku');
        $data = $request->validate($tidakBerlaku ? ['alasan' => ['required', 'string', 'max:500']] : ['berkas_id' => ['required', 'uuid']]);
        $pasang = fn (Spj $s) => $tidakBerlaku
            ? $this->draf->tidakBerlaku($request->user(), $s, $checklist, $data['alasan'])
            : $this->draf->unggah($request->user(), $s, $checklist, $data['berkas_id']);

        $pasang($spj);
        $lain = $request->boolean('semua_peserta') && in_array($checklist->kode, self::DOKUMEN_BERSAMA, true)
            ? $this->spjSeperjalanan($spj)->filter(fn (Spj $s) => $request->user()->can('update', $s))
            : collect();
        $lain->each($pasang);

        return response()->json(['ok' => true, 'disalin' => $lain->count()]);
    }

    /** SPJ peserta lain pada perjalanan dinas yang sama. */
    private function spjSeperjalanan(Spj $spj)
    {
        $perjadin = DB::table('perjadin_peserta')->where('spj_id', $spj->id)->value('perjadin_id');

        return $perjadin === null ? collect() : Spj::whereIn('id', DB::table('perjadin_peserta')
            ->where('perjadin_id', $perjadin)->whereNotNull('spj_id')->where('spj_id', '!=', $spj->id)->select('spj_id'))->get();
    }

    private function aturan(bool $baru): array
    {
        $wajib = $baru ? 'required' : 'sometimes';

        $aturan = [
            'rekening_id' => [$wajib, 'required', 'integer', 'exists:rekening,id'],
            'jenis_belanja_id' => [$wajib, 'required', 'integer', 'exists:jenis_belanja,id'],
            'penerima_id' => ['sometimes', 'nullable', 'integer', 'exists:penerima,id'],
            'uraian' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'rincian' => ['sometimes', 'nullable', 'array:rangka,tempat,tgl_a,tgl_b,no_spt,tgl_spt,alat'],
            'rincian.*' => ['nullable', 'string', 'max:255'],
            'rincian.tgl_a' => ['nullable', 'date_format:Y-m-d'],
            'rincian.tgl_b' => ['nullable', 'date_format:Y-m-d'],
            'rincian.tgl_spt' => ['nullable', 'date_format:Y-m-d'],
            'nominal' => [$wajib, 'required', 'integer', 'min:1', 'max:1000000000000000'],
            'bayar' => [$wajib, 'required', 'in:TUNAI,TRANSFER'],
            'metode' => [$wajib, 'required', 'in:GU,LS'],
            'epurch' => ['sometimes', 'boolean'],
            'tgl_lunas' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];

        return $baru ? ['kegiatan_id' => ['required', 'integer', 'exists:kegiatan,id']] + $aturan : $aturan;
    }
}