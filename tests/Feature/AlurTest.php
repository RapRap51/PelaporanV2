<?php

namespace Tests\Feature;

use App\Layanan\Anggaran;
use App\Models\Spj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Skenario;
use Tests\TestCase;

class AlurTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    private function siap(array $ubah = []): array
    {
        $spj = $this->s->spj($ubah);

        return [$spj, $this->s->lengkapi($spj)];
    }

    private function aksi(Spj $spj, string $aksi, string $peran, array $data = [])
    {
        return $this->actingAs($this->s->user($peran))->postJson("/api/spj/{$spj->id}/aksi", ['aksi' => $aksi] + $data);
    }

    private function angka(int $rekeningId): array
    {
        $a = app(Anggaran::class)->ringkas($rekeningId);

        return [$a['rencana'], $a['proses']];
    }

    public function test_alur_lengkap_sampai_draft_bku(): void
    {
        [$spj, $ids] = $this->siap();
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertOk()->assertJsonPath('status', 'diajukan');
        $this->aksi($spj, 'verifikasi', 'keuangan', ['fisik' => $ids])->assertOk()->assertJsonPath('status', 'terverifikasi');
        $this->aksi($spj, 'validasi', 'ketua')->assertOk()->assertJsonPath('status', 'draft_bku');
        $this->assertSame(['ajukan', 'verifikasi', 'validasi'], DB::table('riwayat')->where('spj_id', $spj->id)->orderBy('id')->pluck('aksi')->all());
    }

    public function test_dokumen_belum_lengkap_tidak_bisa_diajukan(): void
    {
        $spj = $this->s->spj();
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertStatus(422);
    }

    public function test_hanya_pemilik_yang_mengajukan_dan_membatalkan(): void
    {
        [$spj] = $this->siap();
        $this->aksi($spj, 'ajukan', 'keuangan')->assertStatus(403);
        $this->aksi($spj, 'batal', 'admin', ['catatan' => 'x'])->assertStatus(403);
        $this->aksi($spj, 'batal', 'pelaksana')->assertStatus(422);
        $this->aksi($spj, 'batal', 'pelaksana', ['catatan' => 'Tidak jadi'])->assertOk()->assertJsonPath('status', 'batal');
    }

    public function test_verifikator_dibatasi_jenisnya(): void
    {
        [$spj, $ids] = $this->siap(['status' => 'diajukan']);
        $this->aksi($spj, 'verifikasi', 'keuangan_lain', ['fisik' => $ids])->assertStatus(403);
        $this->aksi($spj, 'kembalikan', 'keuangan_lain', ['catatan' => 'x'])->assertStatus(403);
    }

    public function test_ketua_tim_lain_ditolak(): void
    {
        [$spj] = $this->siap(['status' => 'terverifikasi']);
        $this->aksi($spj, 'validasi', 'ketua_lain')->assertStatus(403);
        $this->aksi($spj, 'validasi', 'keuangan')->assertStatus(403);
    }

    public function test_kembalikan_wajib_catatan(): void
    {
        [$spj, $ids] = $this->siap(['status' => 'diajukan']);
        $this->aksi($spj, 'kembalikan', 'keuangan')->assertStatus(422);
        $this->aksi($spj, 'kembalikan', 'keuangan', ['catatan' => 'Kurang tanda tangan'])->assertOk()->assertJsonPath('status', 'dikembalikan');
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertOk();
        $this->aksi($spj, 'verifikasi', 'keuangan', ['fisik' => $ids])->assertOk();
        $this->aksi($spj, 'kembalikan', 'keuangan', ['catatan' => 'x'])->assertStatus(403);
        $this->aksi($spj, 'kembalikan', 'ketua', ['catatan' => 'Periksa lagi'])->assertOk();
        $this->assertSame(0, DB::table('spj_dokumen')->where('spj_id', $spj->id)->where('fisik', true)->count());
    }

    public function test_checklist_fisik_belum_lengkap(): void
    {
        [$spj, $ids] = $this->siap(['status' => 'diajukan']);
        $this->aksi($spj, 'verifikasi', 'keuangan', ['fisik' => array_slice($ids, 1)])->assertStatus(422);
        $this->assertSame('diajukan', $spj->refresh()->status);
    }

    public function test_tanpa_verifikator(): void
    {
        [$spj] = $this->siap();
        $this->s->jenis()->update(['verifikator_id' => null]);
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertStatus(422)->assertJsonPath('message', 'Verifikator jenis belanja ini belum ditetapkan.');

        $this->s->jenis()->update(['verifikator_id' => $this->s->user('keuangan')->id]);
        $this->s->user('keuangan')->update(['aktif' => false]);
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertStatus(422)->assertJsonPath('message', 'Verifikator jenis belanja ini belum ditetapkan.');
    }

    public function test_rencana_pindah_ke_proses(): void
    {
        $r = $this->s->rekening(10_000_000);
        $k = $this->s->kegiatan(['estimasi' => [[$r->id, 4_000_000]]]);
        [$spj] = $this->siap(['kegiatan_id' => $k->id, 'nominal' => 3_000_000]);
        $this->assertSame([4_000_000, 0], $this->angka($r->id));

        $this->aksi($spj, 'ajukan', 'pelaksana')->assertOk();
        $this->assertSame([1_000_000, 3_000_000], $this->angka($r->id));

        $this->aksi($spj, 'kembalikan', 'keuangan', ['catatan' => 'x'])->assertOk();
        $this->assertSame([1_000_000, 3_000_000], $this->angka($r->id));
    }

    public function test_dua_pengajuan_berebut_sisa(): void
    {
        $r = $this->s->rekening(10_000_000);
        [$a] = $this->siap(['rekening_id' => $r->id, 'nominal' => 6_000_000]);
        [$b] = $this->siap(['rekening_id' => $r->id, 'nominal' => 6_000_000]);

        $this->aksi($a, 'ajukan', 'pelaksana')->assertOk();
        $this->aksi($b, 'ajukan', 'pelaksana')->assertStatus(422);
        $this->assertSame('draf', $b->refresh()->status);
    }

    public function test_ajukan_ulang_tidak_dihitung_dua_kali(): void
    {
        $r = $this->s->rekening(10_000_000);
        [$spj] = $this->siap(['rekening_id' => $r->id, 'nominal' => 8_000_000]);
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertOk();
        $this->aksi($spj, 'kembalikan', 'keuangan', ['catatan' => 'x'])->assertOk();
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertOk();
    }

    public function test_tanpa_tanggal_lunas_atau_penerima_ditolak(): void
    {
        [$a] = $this->siap(['tgl_lunas' => null]);
        $this->aksi($a, 'ajukan', 'pelaksana')->assertStatus(422);
        [$b] = $this->siap(['penerima_id' => null]);
        $this->aksi($b, 'ajukan', 'pelaksana')->assertStatus(422);
    }

    public function test_lompat_status_ditolak(): void
    {
        [$spj, $ids] = $this->siap();
        $this->aksi($spj, 'validasi', 'ketua')->assertStatus(422);
        $this->aksi($spj, 'verifikasi', 'keuangan', ['fisik' => $ids])->assertStatus(422);
        $this->aksi($spj, 'selesai', 'keuangan')->assertStatus(422);
    }

    public function test_dasbor_menunjukkan_tertahan_di_siapa(): void
    {
        [$spj] = $this->siap();
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertOk();
        $this->getJson('/api/dasbor?tahun=2027')->assertOk()
            ->assertJsonPath('tertahan.0.id', $spj->id)
            ->assertJsonPath('tertahan.0.status', 'diajukan')
            ->assertJsonPath('tertahan.0.menunggu', $this->s->user('keuangan')->nama);
    }
}