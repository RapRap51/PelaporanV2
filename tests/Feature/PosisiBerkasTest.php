<?php

namespace Tests\Feature;

use App\Layanan\DraftBku;
use App\Models\Spj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Skenario;
use Tests\TestCase;

class PosisiBerkasTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    private function terima(Spj $spj, string $posisi, string $peran)
    {
        return $this->actingAs($this->s->user($peran))->postJson("/api/spj/{$spj->id}/berkas-fisik", ['posisi' => $posisi]);
    }

    public function test_awal_di_pelaksana(): void
    {
        $this->assertSame('pelaksana', $this->s->spj()->posisi_berkas);
    }

    public function test_hanya_penerima_yang_mencatat(): void
    {
        $spj = $this->s->spj();

        $this->terima($spj, 'keuangan', 'pelaksana')->assertStatus(403);
        $this->terima($spj, 'keuangan', 'keuangan_lain')->assertStatus(403);
        $this->terima($spj, 'ketua_tim', 'ketua_lain')->assertStatus(403);
        $this->terima($spj, 'pelaksana', 'pelaksana_lain')->assertStatus(403);
        $this->terima($spj, 'gudang', 'pelaksana')->assertStatus(422);
        $this->terima($spj, 'keuangan', 'keuangan')->assertOk();
        $this->assertSame('keuangan', $spj->refresh()->posisi_berkas);
        $this->terima($spj, 'ketua_tim', 'ketua')->assertOk();
        $this->terima($spj, 'pelaksana', 'pelaksana')->assertOk();
    }

    public function test_boleh_dicatat_walau_terkunci_tetapi_tidak_bila_batal(): void
    {
        $this->terima($this->s->spj(['status' => 'selesai']), 'keuangan', 'keuangan')->assertOk();
        $this->terima($this->s->spj(['status' => 'batal']), 'keuangan', 'keuangan')->assertStatus(422);
    }

    public function test_verifikasi_menetapkan_keuangan_dan_pencatatan_tidak_mengeluarkan_dari_draft_bku(): void
    {
        $spj = $this->s->draftBku();
        $this->assertSame('keuangan', $spj->posisi_berkas);

        $this->terima($spj, 'ketua_tim', 'ketua')->assertOk();
        $this->assertTrue(app(DraftBku::class)->baris(2027, null)->contains('id', $spj->id));
        $this->actingAs($this->s->user('pelaksana'))->getJson('/api/dasbor?tahun=2027')->assertJsonPath('tertahan.0.posisi_berkas', 'ketua_tim');
    }
}