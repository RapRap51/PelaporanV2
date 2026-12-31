<?php

namespace Tests\Feature;

use App\Layanan\Anggaran;
use App\Layanan\DraftBku;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Skenario;
use Tests\TestCase;

class DraftBkuTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    private function kirim(array $ids, string $peran = 'keuangan')
    {
        return $this->actingAs($this->s->user($peran))->postJson('/api/draft-bku/kirim', ['ids' => $ids]);
    }

    private function aksi(int $id, string $aksi, string $peran = 'keuangan', array $data = [])
    {
        return $this->actingAs($this->s->user($peran))->postJson("/api/spj/$id/aksi", ['aksi' => $aksi] + $data);
    }

    private function angka(int $rekeningId): array
    {
        $a = app(Anggaran::class)->ringkas($rekeningId);

        return [$a['proses'], $a['realisasi'], $a['sisa_riil']];
    }

    private function idBaris(): array
    {
        return app(DraftBku::class)->baris(2027, null)->pluck('id')->all();
    }

    public function test_status_dipaksa_tanpa_riwayat_tidak_masuk_bku(): void
    {
        $sah = $this->s->draftBku();
        $palsu = $this->s->spj();
        DB::table('spj')->where('id', $palsu->id)->update(['status' => 'draft_bku']);

        $this->assertSame([$sah->id], $this->idBaris());
        $this->kirim([$sah->id, $palsu->id])->assertStatus(422);
        $this->assertSame('draft_bku', $sah->refresh()->status);
    }

    public function test_persetujuan_lama_tidak_berlaku_setelah_dikembalikan(): void
    {
        $spj = $this->s->draftBku();
        $this->kirim([$spj->id])->assertOk();
        $this->aksi($spj->id, 'koreksi', 'keuangan', ['catatan' => 'x'])->assertOk();
        DB::table('spj')->where('id', $spj->id)->update(['status' => 'draft_bku']);

        $this->assertSame([], $this->idBaris());
    }

    public function test_kirim_hanya_oleh_pengelola_keuangan(): void
    {
        $spj = $this->s->draftBku();
        $this->kirim([$spj->id], 'pelaksana')->assertStatus(403);
        $this->kirim([$spj->id], 'keuangan_lain')->assertOk();
        $this->assertSame('terkirim', $spj->refresh()->status);
        $this->assertNotNull($spj->dikirim_at);
    }

    public function test_realisasi_hanya_setelah_selesai(): void
    {
        $r = $this->s->rekening(10_000_000);
        $spj = $this->s->draftBku(['rekening_id' => $r->id, 'nominal' => 3_000_000]);
        $this->kirim([$spj->id])->assertOk();
        $this->assertSame([3_000_000, 0, 10_000_000], $this->angka($r->id));
        $this->aksi($spj->id, 'selesai')->assertOk();
        $this->assertSame([0, 3_000_000, 7_000_000], $this->angka($r->id));
    }

    public function test_koreksi_mengembalikan_angka_ke_proses(): void
    {
        $r = $this->s->rekening(10_000_000);
        $spj = $this->s->draftBku(['rekening_id' => $r->id, 'nominal' => 3_000_000]);
        $this->kirim([$spj->id])->assertOk();
        $this->aksi($spj->id, 'selesai')->assertOk();
        $this->aksi($spj->id, 'koreksi')->assertStatus(422);
        $this->aksi($spj->id, 'koreksi', 'keuangan', ['catatan' => 'Salah nominal'])->assertOk()->assertJsonPath('status', 'dikembalikan');
        $this->assertSame([3_000_000, 0, 10_000_000], $this->angka($r->id));
    }

    public function test_selesai_oleh_bukan_verifikatornya_ditolak(): void
    {
        $spj = $this->s->draftBku();
        $this->kirim([$spj->id])->assertOk();
        $this->aksi($spj->id, 'selesai', 'keuangan_lain')->assertStatus(403);
    }
}