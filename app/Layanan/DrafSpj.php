<?php

namespace App\Layanan;

use App\Models\Berkas;
use App\Models\Checklist;
use App\Models\JenisBelanja;
use App\Models\Kegiatan;
use App\Models\Rekening;
use App\Models\Spj;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Membuat dan memperbaiki SPJ. Setelah diajukan tidak ada yang bisa mengubahnya. */
class DrafSpj
{
    public function __construct(private Anggaran $anggaran) {}

    public function buat(User $u, array $data, ?array $komponen = null): Spj
    {
        return DB::transaction(function () use ($u, $data, $komponen) {
            $kegiatan = Kegiatan::findOrFail($data['kegiatan_id']);
            abort_if($kegiatan->ditutup_at !== null, 422, 'Kegiatan sudah ditutup.');
            $this->cocokkanTahun($kegiatan, $data['rekening_id']);
            CocokJenis::periksa($data['rekening_id'], $data['jenis_belanja_id']);

            if (blank($data['uraian'] ?? null)) {
                $data['uraian'] = Uraian::susun(JenisBelanja::findOrFail($data['jenis_belanja_id']), $kegiatan, $data['rincian'] ?? null);
            }

            $spj = new Spj($data);
            $spj->forceFill(['pemilik_id' => $u->id, 'status' => 'draf', 'komponen' => $komponen])->save();
            $spj->catat($u, 'buat');

            return $spj->refresh();
        });
    }

    public function ubah(User $u, Spj $spj, array $data, ?array $komponen = null): Spj
    {
        return DB::transaction(function () use ($u, $spj, $data, $komponen) {
            $spj = $this->kunci($u, $spj);
            unset($data['kegiatan_id']);
            $susunUlang = array_key_exists('uraian', $data) && blank($data['uraian']);
            if ($susunUlang) {
                unset($data['uraian']);
            }

            $lama = $spj->attributesToArray();
            $spj->fill($data);
            if ($komponen !== null && $spj->komponen != $komponen) {
                $spj->forceFill(['komponen' => $komponen]);
            }
            if ($susunUlang) {
                $spj->uraian = Uraian::susun(JenisBelanja::findOrFail($spj->jenis_belanja_id), $spj->kegiatan, $spj->rincian);
            }
            $perubahan = [];
            foreach (array_keys($spj->getDirty()) as $kolom) {
                $perubahan[$kolom] = [$lama[$kolom] ?? null, $spj->attributesToArray()[$kolom]];
            }
            if ($perubahan === []) {
                return $spj;
            }

            if (isset($perubahan['rekening_id'])) {
                $this->cocokkanTahun($spj->kegiatan, $spj->rekening_id);
            }

            if (isset($perubahan['rekening_id']) || isset($perubahan['jenis_belanja_id'])) {
                CocokJenis::periksa($spj->rekening_id, $spj->jenis_belanja_id);
            }

            // Selama dikembalikan, nominalnya tetap dihitung Dalam Proses, jadi kenaikan harus muat.
            $membesar = $spj->status === 'dikembalikan'
                && (isset($perubahan['rekening_id']) || (isset($perubahan['nominal']) && $spj->nominal > $lama['nominal']));
            if ($membesar) {
                $this->anggaran->kunci([$spj->rekening_id]);
            }

            $spj->save();
            abort_if($membesar && $this->anggaran->ringkas($spj->rekening_id)['sisa_tersedia'] < 0, 422, 'Nominal melebihi sisa tersedia.');
            $spj->catat($u, 'ubah', '', $perubahan);

            return $spj->refresh();
        });
    }

    public function unggah(User $u, Spj $spj, Checklist $dokumen, string $berkasId): void
    {
        DB::transaction(function () use ($u, $spj, $dokumen, $berkasId) {
            $spj = $this->kunci($u, $spj);
            abort_unless(Checklist::untuk($spj)->contains('id', $dokumen->id), 422, 'Dokumen itu tidak berlaku untuk SPJ ini.');
            abort_unless(Berkas::where('id', $berkasId)->where('user_id', $u->id)->exists(), 422, 'Berkas harus Anda unggah sendiri.');

            DB::table('spj_dokumen')->updateOrInsert(
                ['spj_id' => $spj->id, 'checklist_id' => $dokumen->id], ['berkas_id' => $berkasId, 'fisik' => false, 'tidak_berlaku' => false, 'catatan' => ''],
            );
            $spj->catat($u, 'unggah', $dokumen->nama);
        });
    }

    public function tidakBerlaku(User $u, Spj $spj, Checklist $dokumen, string $alasan): void
    {
        DB::transaction(function () use ($u, $spj, $dokumen, $alasan) {
            $spj = $this->kunci($u, $spj);
            abort_unless(Checklist::untuk($spj)->contains('id', $dokumen->id), 422, 'Dokumen itu tidak berlaku untuk SPJ ini.');

            DB::table('spj_dokumen')->updateOrInsert(
                ['spj_id' => $spj->id, 'checklist_id' => $dokumen->id],
                ['berkas_id' => null, 'fisik' => false, 'tidak_berlaku' => true, 'catatan' => $alasan],
            );
            $spj->catat($u, 'tidak_berlaku', "{$dokumen->nama}: $alasan");
        });
    }

    /** Mengunci baris SPJ lalu memeriksa hak ubah pada keadaan terbaru. */
    private function kunci(User $u, Spj $spj): Spj
    {
        $spj = Spj::lockForUpdate()->findOrFail($spj->id);
        abort_unless($u->can('update', $spj), 403, 'SPJ hanya bisa diubah pemiliknya saat Draf atau Dikembalikan.');

        return $spj;
    }

    private function cocokkanTahun(Kegiatan $kegiatan, int|string $rekeningId): void
    {
        abort_unless(
            Rekening::where('id', $rekeningId)->where('tahun', $kegiatan->tahun)->exists(),
            422, "Rekening harus dari anggaran tahun {$kegiatan->tahun}.",
        );
    }
}