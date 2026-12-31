<?php

namespace Tests\Feature;

use App\Models\Checklist;
use App\Models\Perjadin;
use App\Models\Spj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Skenario;
use Tests\TestCase;

class DokumenBersamaTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    private Spj $a;

    private Spj $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
        $p = $this->s->perjadin();
        $this->sebagai()->postJson("/api/perjadin/{$p->id}/spj", ['tgl_lunas' => '2027-03-15', 'bayar' => 'TRANSFER', 'metode' => 'GU'])->assertOk();
        [$this->a, $this->b] = Perjadin::find($p->id)->peserta->map(fn ($o) => $o->spj)->all();
    }

    private function sebagai(string $peran = 'pelaksana')
    {
        return $this->actingAs($this->s->user($peran));
    }

    private function dokumen(string $kode): Checklist
    {
        return Checklist::untuk($this->a)->firstWhere('kode', $kode);
    }

    private function pasang(string $kode, array $isi)
    {
        return $this->sebagai()->putJson("/api/spj/{$this->a->id}/dokumen/{$this->dokumen($kode)->id}", $isi);
    }

    private function baris(Spj $spj, string $kode)
    {
        return DB::table('spj_dokumen')->where('spj_id', $spj->id)->where('checklist_id', $this->dokumen($kode)->id)->first();
    }

    public function test_dokumen_bersama_disalin_ke_peserta_lain(): void
    {
        $berkas = $this->s->berkas();
        $this->pasang('spt', ['berkas_id' => $berkas->id, 'semua_peserta' => true])->assertOk()->assertJsonPath('disalin', 1);
        $this->assertSame($berkas->id, $this->baris($this->b, 'spt')->berkas_id);

        $this->pasang('undangan', ['tidak_berlaku' => true, 'alasan' => 'Tanpa undangan', 'semua_peserta' => true])->assertOk();
        $this->assertSame('Tanpa undangan', $this->baris($this->b, 'undangan')->catatan);
    }

    public function test_detail_spj_mengirim_kode_dokumen(): void
    {
        $kode = $this->sebagai()->getJson("/api/spj/{$this->a->id}")->assertOk()->json('dokumen.*.kode');

        $this->assertContains('spt', $kode);
    }

    public function test_tanpa_centang_dan_dokumen_pribadi_tidak_disalin(): void
    {
        $berkas = $this->s->berkas();
        $this->pasang('spt', ['berkas_id' => $berkas->id])->assertOk()->assertJsonPath('disalin', 0);
        $this->pasang('hotel', ['berkas_id' => $berkas->id, 'semua_peserta' => true])->assertOk()->assertJsonPath('disalin', 0);
        $this->assertSame(0, DB::table('spj_dokumen')->where('spj_id', $this->b->id)->count());
    }

    public function test_spj_yang_sudah_diajukan_tidak_tersentuh(): void
    {
        $this->b->forceFill(['status' => 'diajukan'])->save();
        $this->assertSame('diajukan', $this->b->fresh()->status);
        $this->pasang('spt', ['berkas_id' => $this->s->berkas()->id, 'semua_peserta' => true])->assertOk()->assertJsonPath('disalin', 0);
        $this->assertNull($this->baris($this->b, 'spt'));
    }
}
