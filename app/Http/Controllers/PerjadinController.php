<?php

namespace App\Http\Controllers;

use App\Layanan\Perjadin\Hitung;
use App\Layanan\Perjadin\SimpanPerjadin;
use App\Layanan\Perjadin\SpjPerjadin;
use App\Layanan\Terbilang;
use App\Models\Perjadin;
use App\Models\PerjadinPeserta;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PerjadinController extends Controller
{
    public function __construct(private SimpanPerjadin $simpan) {}

    public function index(Request $request)
    {
        $data = $request->validate(['kegiatan' => ['required', 'integer', 'min:1']]);

        return Perjadin::with('peserta')->where('kegiatan_id', $data['kegiatan'])->orderBy('id')->get()
            ->map(fn (Perjadin $p) => $p->only('id', 'tujuan', 'pembuat_id') + [
                'tgl_berangkat' => $p->tgl_berangkat->format('Y-m-d'), 'tgl_kembali' => $p->tgl_kembali->format('Y-m-d'),
                'jumlah_peserta' => $p->peserta->count(), 'total' => $p->hitung()['total'],
            ]);
    }

    /** Akun yang bisa ditugaskan: aktif dan sudah punya tingkat biaya. */
    public function pegawai()
    {
        return User::where('aktif', true)->whereNotNull('tingkat')->orderBy('nama')->get(['id', 'nama', 'jabatan', 'tingkat']);
    }

    public function show(Request $request, Perjadin $perjadin)
    {
        return response()->json($this->tampil($perjadin->load('peserta.user', 'peserta.spj'), $request->user()));
    }

    public function store(Request $request)
    {
        // Dengan isian "kegiatan", kegiatannya didaftarkan sekaligus (pop up "+ Perjalanan Dinas").
        $baru = $request->has('kegiatan');
        $aturan = $this->aturan(lengkap: true);
        if ($baru) {
            $aturan['kegiatan_id'] = ['prohibited'];
            $aturan += [
                'kegiatan' => ['present', 'array'],
                'kegiatan.tim_id' => ['nullable', 'integer', 'exists:tim,id'],
                'kegiatan.mendesak' => ['sometimes', 'boolean'],
                'kegiatan.alasan' => ['nullable', 'string', 'max:1000'],
                'kegiatan.dasar_berkas_id' => ['nullable', 'uuid', 'exists:berkas,id'],
            ];
        }
        $data = $request->validate($aturan);
        $p = $baru
            ? $this->simpan->simpanBaru($request->user(), $data)
            : $this->simpan->simpan($request->user(), null, $data);

        return response()->json($this->tampil($p, $request->user()), 201);
    }

    public function update(Request $request, Perjadin $perjadin)
    {
        abort_unless($perjadin->pembuat_id === $request->user()->id, 403, 'Hanya pembuat perjalanan yang bisa mengubahnya.');
        $p = $this->simpan->simpan($request->user(), $perjadin, $request->validate($this->aturan(lengkap: true)));

        return response()->json($this->tampil($p, $request->user()));
    }

    public function spj(Request $request, Perjadin $perjadin, SpjPerjadin $spj)
    {
        abort_unless($perjadin->pembuat_id === $request->user()->id, 403, 'Hanya pembuat perjalanan yang bisa membuat SPJ-nya.');
        $isi = $request->validate([
            /* Boleh menyusul: wajib baru saat SPJ diajukan. Yang kosong dibuang agar tidak menimpa tanggal yang sudah diisi. */
            'tgl_lunas' => ['nullable', 'date_format:Y-m-d'],
            'bayar' => ['required', 'in:TUNAI,TRANSFER'],
            'metode' => ['required', 'in:GU,LS'],
        ]);

        return response()->json($spj->buat($request->user(), $perjadin, array_filter($isi)));
    }

    /** Isi SPD, rincian biaya, surat tidak menginap, dan daftar pengeluaran riil. */
    public function dokumen(Perjadin $perjadin)
    {
        $perjadin->load('peserta.user', 'peserta.spj', 'kegiatan');
        $hasil = $perjadin->hitung();
        $pejabat = json_decode(DB::table('pengaturan')->where('kunci', 'kuitansi')->value('nilai') ?? '{}', true);
        $rekening = DB::table('rekening')->where('id', $perjadin->rekening_id)->first(['kode', 'nama']);

        return response()->json([
            'unit' => $pejabat['unit_nama'] ?? null, 'kedudukan' => $pejabat['kedudukan'] ?? null,
            'ppk' => $pejabat['ppk'] ?? null, 'bendahara' => $pejabat['bendahara'] ?? null, 'pemberi' => $pejabat['pemberi'] ?? null,
            'akun' => "{$rekening->kode} {$rekening->nama}",
            'lumpsum_persen' => $perjadin->tarif['lumpsum_persen'],
            'hari' => $hasil['hari'],
            'perjalanan' => collect($perjadin->attributesToArray())->except('tarif')->all(),
            'peserta' => $perjadin->peserta->values()->map(function (PerjadinPeserta $o, int $i) use ($hasil) {
                $biaya = $hasil['peserta'][$i];
                $riil = collect($o->nyata ?? [])->filter(fn ($n, $k) => $n['tanpa_bukti'] && ($k !== 'inap' || $o->menginap))
                    // Yang dicantumkan tidak boleh melebihi yang dihitung (mis. hotel di atas standar).
                    ->map(fn ($n, $k) => ['komponen' => $k, 'uraian' => $n['uraian'], 'nominal' => min($n['nominal'], $biaya[$k])])
                    ->filter(fn ($n) => $n['nominal'] > 0)->values();

                return [
                    'nama' => $o->user->nama, 'nip' => $o->user->nip, 'pangkat' => $o->user->pangkat,
                    'golongan' => $o->user->golongan, 'jabatan' => $o->user->jabatan, 'tingkat' => $o->tingkat,
                    'menginap' => $o->menginap, 'malam' => $biaya['malam'],
                    'biaya' => collect($biaya)->except('malam')->all(),
                    'terbilang' => ucfirst(Terbilang::dari($biaya['total'])).' rupiah',
                    'riil' => $riil,
                    'ada_spj' => $o->spj !== null && $o->spj->status !== 'batal',
                ];
            }),
        ]);
    }

    /** Pratinjau hitungan tanpa menyimpan. */
    public function hitung(Request $request)
    {
        $data = $request->validate($this->aturan(lengkap: false) + ['id' => ['nullable', 'integer']]);
        $lama = empty($data['id']) ? null : Perjadin::findOrFail($data['id']);
        [$isian, $peserta] = $this->simpan->siapkan($data, $lama);

        return response()->json([
            'jarak_km' => $isian['jarak_km'], 'bbm_harga' => $isian['bbm_harga'], 'tol' => $isian['tol'],
            'standar' => $this->standar($isian),
            'hasil' => Hitung::hitung($isian, array_map(fn ($o) => ['nyata' => $o['nyata'] ?? []] + $o, $peserta), $isian['tarif']),
        ]);
    }

    private function tampil(Perjadin $p, User $u): array
    {
        return collect($p->attributesToArray())->except('tarif')->all() + [
            'peserta' => $p->peserta->map(fn (PerjadinPeserta $o) => collect($o->attributesToArray())->all() + [
                'nama' => $o->user->nama, 'jabatan' => $o->user->jabatan, 'spj_status' => $o->spj?->status,
            ])->all(),
            'hasil' => $p->hitung(),
            'standar' => $this->standar($p->attributesToArray()),
            'bisa_ubah' => $p->pembuat_id === $u->id,
            'terkunci' => $p->peserta->contains(fn (PerjadinPeserta $o) => $o->spj && ! in_array($o->spj->status, [...SpjPerjadin::BISA_DIUBAH, 'batal'], true)),
        ];
    }

    /** Harga BBM dan tol menurut salinan tarif, sebagai pembanding harga yang dipakai. */
    private function standar(array $isian): array
    {
        return [
            'bbm_harga' => collect($isian['tarif']['bbm'])->firstWhere('jenis', $isian['bbm_jenis'])['harga'] ?? 0,
            'tol' => Hitung::tol($isian['asal'], $isian['tujuan'], $isian['tarif']),
        ];
    }

    private function aturan(bool $lengkap): array
    {
        $uang = ['nullable', 'integer', 'min:0', 'max:1000000000'];
        $wajib = $lengkap ? 'required' : 'nullable';

        return [
            'kegiatan_id' => [$wajib, 'integer', 'exists:kegiatan,id'],
            'rekening_id' => [$wajib, 'integer', 'exists:rekening,id'],
            'asal' => ['required', 'string', 'max:60'],
            'tujuan' => ['required', 'string', 'max:60'],
            'jarak_km' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'lebih_8_jam' => ['sometimes', 'boolean'],
            'tgl_berangkat' => ['required', 'date_format:Y-m-d'],
            'tgl_kembali' => ['required', 'date_format:Y-m-d'],
            'maksud' => [$wajib, 'string', 'max:500'],
            'dasar' => [$wajib, 'string', 'max:500'],
            'no_spt' => ['nullable', 'string', 'max:100'],
            'tgl_spt' => ['nullable', 'date_format:Y-m-d'],
            'kendaraan' => ['required', 'in:dinas,pribadi,sewa,umum'],
            'bbm_jenis' => ['nullable', 'string', 'max:60'],
            'bbm_harga' => $uang,
            'tol' => $uang,
            'peserta' => ['required', 'array', 'min:1', 'max:30'],
            'peserta.*.user_id' => ['required', 'integer'],
            'peserta.*.menginap' => ['sometimes', 'boolean'],
            'peserta.*.hotel_harga' => $uang,
            'peserta.*.transport' => $uang,
            'peserta.*.nyata' => ['nullable', 'array:bbm,tol,transport,inap'],
            'peserta.*.nyata.*' => ['array:nominal,tanpa_bukti,uraian'],
            'peserta.*.nyata.*.nominal' => $uang,
            'peserta.*.nyata.*.tanpa_bukti' => ['sometimes', 'boolean'],
            'peserta.*.nyata.*.uraian' => ['nullable', 'string', 'max:255'],
        ];
    }
}
