<?php

namespace Tests\Feature;

use App\Layanan\Anggaran;
use App\Models\Spj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Skenario;
use Tests\TestCase;

class AkunNonaktifTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    private function batal(Spj $spj, string $peran, string $catatan = 'Pegawai pindah')
    {
        return $this->actingAs($this->s->user($peran))->postJson("/api/spj/{$spj->id}/aksi", ['aksi' => 'batal', 'catatan' => $catatan]);
    }

    public function test_admin_membatalkan_spj_akun_nonaktif(): void
    {
        $r = $this->s->rekening(10_000_000);
        $spj = $this->s->spj(['rekening_id' => $r->id, 'status' => 'dikembalikan']);

        $this->batal($spj, 'admin')->assertStatus(403);
        $this->s->user('pelaksana')->update(['aktif' => false]);

        foreach (['keuangan', 'koordinator', 'ketua_lain', 'pelaksana_lain'] as $peran) {
            $this->batal($spj, $peran)->assertStatus(403);
        }
        $this->batal($spj, 'admin', '')->assertStatus(422);
        $this->batal($spj, 'admin')->assertOk();

        $this->assertSame('batal', $spj->refresh()->status);
        $this->assertSame(0, app(Anggaran::class)->ringkas($r->id)['proses']);
    }

    public function test_ketua_tim_kegiatan_juga_bisa(): void
    {
        $spj = $this->s->spj(['status' => 'dikembalikan']);
        $this->batal($spj, 'ketua')->assertStatus(403);
        $this->s->user('pelaksana')->update(['aktif' => false]);
        $this->batal($spj, 'ketua')->assertOk();
    }

    public function test_status_lain_tetap_tidak_bisa_dibatalkan(): void
    {
        $spj = $this->s->spj(['status' => 'diajukan']);
        $this->s->user('pelaksana')->update(['aktif' => false]);
        $this->batal($spj, 'admin')->assertStatus(422);
    }
}