<?php

namespace Tests\Feature;

use App\Layanan\Anggaran;
use App\Models\Spj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Skenario;
use Tests\TestCase;

class SpjDrafTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
        $this->actingAs($this->s->user('pelaksana'));
    }

    private function buatSpj(array $ubah = [])
    {
        return $this->postJson('/api/spj', $this->s->dataSpj($ubah));
    }

    public function test_kiriman_rekayasa_diabaikan(): void
    {
        $id = $this->buatSpj(['status' => 'draft_bku', 'impor' => true, 'no' => 1, 'pemilik_id' => 999, 'dikirim_at' => '2027-01-01'])
            ->assertCreated()->json('id');
        $spj = Spj::find($id);
        $this->assertSame('draf', $spj->status);
        $this->assertSame($this->s->user('pelaksana')->id, $spj->pemilik_id);
        $this->assertNull($spj->dikirim_at);

        $this->putJson("/api/spj/$id", ['status' => 'selesai', 'pemilik_id' => 999])->assertOk();
        $this->assertSame(['draf', $this->s->user('pelaksana')->id], [$spj->refresh()->status, $spj->pemilik_id]);
    }

    public function test_nominal_tidak_sah(): void
    {
        foreach ([0, -1, '1.500.000', 10.5] as $n) {
            $this->buatSpj(['nominal' => $n])->assertStatus(422);
        }
        $this->assertSame(0, Spj::count());
    }

    public function test_keuangan_tidak_bisa_mengubah_nominal_di_status_apa_pun(): void
    {
        foreach (['draf', 'diajukan', 'dikembalikan'] as $status) {
            $spj = $this->s->spj(['status' => $status]);
            $this->actingAs($this->s->user('keuangan'))->putJson("/api/spj/{$spj->id}", ['nominal' => 1])->assertStatus(403);
            $this->actingAs($this->s->user('admin'))->putJson("/api/spj/{$spj->id}", ['nominal' => 1])->assertStatus(403);
            $this->assertSame(500_000, $spj->refresh()->nominal);
        }
    }

    public function test_pemilik_terkunci_setelah_diajukan(): void
    {
        foreach (['diajukan', 'terverifikasi', 'draft_bku', 'terkirim', 'selesai', 'batal'] as $status) {
            $spj = $this->s->spj(['status' => $status]);
            $dok = \App\Models\Checklist::untuk($spj)->first();
            $this->putJson("/api/spj/{$spj->id}", ['nominal' => 1])->assertStatus(403);
            $this->putJson("/api/spj/{$spj->id}/dokumen/{$dok->id}", ['berkas_id' => $this->s->berkas()->id])->assertStatus(403);
        }
    }

    public function test_unggah_dokumen_hanya_yang_berlaku_dan_milik_sendiri(): void
    {
        $spj = $this->s->spj();
        $dok = \App\Models\Checklist::untuk($spj)->first();
        $lain = \App\Models\Checklist::where('grup', 'perjadin')->first();

        $this->putJson("/api/spj/{$spj->id}/dokumen/{$lain->id}", ['berkas_id' => $this->s->berkas()->id])->assertStatus(422);
        $this->putJson("/api/spj/{$spj->id}/dokumen/{$dok->id}", ['berkas_id' => $this->s->berkas($this->s->user('keuangan')->id)->id])->assertStatus(422);
        $this->putJson("/api/spj/{$spj->id}/dokumen/{$dok->id}", ['berkas_id' => $this->s->berkas()->id])->assertOk();
        $this->assertSame(1, DB::table('spj_dokumen')->where('spj_id', $spj->id)->count());
    }

    public function test_perubahan_saat_dikembalikan_tercatat(): void
    {
        $spj = $this->s->spj(['status' => 'dikembalikan']);
        $this->putJson("/api/spj/{$spj->id}", ['nominal' => 450_000])->assertOk();
        $r = DB::table('riwayat')->where('spj_id', $spj->id)->latest('id')->first();
        $this->assertSame(['nominal' => [500_000, 450_000]], json_decode($r->perubahan, true));
    }

    public function test_perbaikan_tidak_boleh_menaikkan_melebihi_sisa(): void
    {
        $r = $this->s->rekening(1_000_000);
        $spj = $this->s->spj(['rekening_id' => $r->id, 'status' => 'dikembalikan']);
        $this->putJson("/api/spj/{$spj->id}", ['nominal' => 1_000_001])->assertStatus(422);
        $this->assertSame(500_000, $spj->refresh()->nominal);
        $this->assertSame(500_000, app(Anggaran::class)->ringkas($r->id)['proses']);
        $this->putJson("/api/spj/{$spj->id}", ['nominal' => 1_000_000])->assertOk();
    }

    public function test_semua_anggota_bisa_melihat(): void
    {
        $spj = $this->s->spj();
        $this->actingAs($this->s->user('pelaksana_lain'));
        $this->getJson("/api/spj/{$spj->id}")->assertOk()->assertJsonPath('id', $spj->id);
        $this->getJson('/api/spj')->assertOk()->assertJsonCount(1);
    }

    public function test_spj_harus_dari_kegiatan_terbuka(): void
    {
        $data = $this->s->dataSpj();
        $this->postJson('/api/spj', ['kegiatan_id' => null] + $data)->assertStatus(422);
        DB::table('kegiatan')->where('id', $data['kegiatan_id'])->update(['ditutup_at' => now()]);
        $this->postJson('/api/spj', $data)->assertStatus(422);
    }
}