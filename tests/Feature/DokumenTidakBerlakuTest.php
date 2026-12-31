<?php

namespace Tests\Feature;

use App\Models\Checklist;
use App\Models\Spj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Skenario;
use Tests\TestCase;

class DokumenTidakBerlakuTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    /** SPJ perjadin lengkap kecuali invoice hotel. @return array{Spj, Checklist, int[]} */
    private function tanpaHotel(): array
    {
        $spj = $this->s->spj(['jenis_belanja_id' => $this->s->jenis('perjadin')->id]);
        $ids = $this->s->lengkapi($spj);
        $hotel = Checklist::untuk($spj)->firstWhere('kode', 'hotel');
        DB::table('spj_dokumen')->where(['spj_id' => $spj->id, 'checklist_id' => $hotel->id])->delete();

        return [$spj, $hotel, array_values(array_diff($ids, [$hotel->id]))];
    }

    private function tandai(Spj $spj, Checklist $c, array $data, string $peran = 'pelaksana')
    {
        return $this->actingAs($this->s->user($peran))->putJson("/api/spj/{$spj->id}/dokumen/{$c->id}", $data);
    }

    private function aksi(Spj $spj, string $aksi, string $peran, array $data = [])
    {
        return $this->actingAs($this->s->user($peran))->postJson("/api/spj/{$spj->id}/aksi", ['aksi' => $aksi] + $data);
    }

    public function test_alasan_wajib(): void
    {
        [$spj, $hotel] = $this->tanpaHotel();

        $this->tandai($spj, $hotel, ['tidak_berlaku' => true])->assertStatus(422);
        $this->tandai($spj, $hotel, ['tidak_berlaku' => true, 'alasan' => '   '])->assertStatus(422);
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertStatus(422);
    }

    public function test_bisa_diajukan_dan_alasan_terlihat_verifikator(): void
    {
        [$spj, $hotel, $fisik] = $this->tanpaHotel();

        $this->tandai($spj, $hotel, ['tidak_berlaku' => true, 'alasan' => 'Pulang hari, tidak menginap'])->assertOk();
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertOk();

        $isi = $this->actingAs($this->s->user('keuangan'))->getJson("/api/spj/{$spj->id}")->assertOk();
        $dok = collect($isi->json('dokumen'))->firstWhere('checklist_id', $hotel->id);
        $this->assertTrue($dok['tidak_berlaku']);
        $this->assertSame('Pulang hari, tidak menginap', $dok['alasan']);
        $this->assertStringContainsString('Pulang hari', collect($isi->json('riwayat'))->firstWhere('aksi', 'tidak_berlaku')['catatan']);

        // Dokumen yang tidak berlaku tidak punya berkas fisik untuk dicentang.
        $this->aksi($spj, 'verifikasi', 'keuangan', ['fisik' => $fisik])->assertOk();
    }

    public function test_unggah_menghapus_tanda_dan_sebaliknya(): void
    {
        [$spj, $hotel] = $this->tanpaHotel();
        $baris = fn () => DB::table('spj_dokumen')->where(['spj_id' => $spj->id, 'checklist_id' => $hotel->id])->first();

        $this->tandai($spj, $hotel, ['tidak_berlaku' => true, 'alasan' => 'x'])->assertOk();
        $this->tandai($spj, $hotel, ['berkas_id' => $this->s->berkas()->id])->assertOk();
        $this->assertFalse($baris()->tidak_berlaku);
        $this->assertSame('', $baris()->catatan);

        $this->tandai($spj, $hotel, ['tidak_berlaku' => true, 'alasan' => 'x'])->assertOk();
        $this->assertNull($baris()->berkas_id);
    }

    public function test_hanya_pemilik_selama_belum_diajukan(): void
    {
        [$spj, $hotel] = $this->tanpaHotel();
        $data = ['tidak_berlaku' => true, 'alasan' => 'x'];

        $this->tandai($spj, $hotel, $data, 'keuangan')->assertStatus(403);
        $this->tandai($spj, $hotel, $data)->assertOk();
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertOk();
        $this->tandai($spj, $hotel, $data)->assertStatus(403);
    }

    public function test_verifikasi_ditolak_bila_ada_dokumen_tanpa_berkas(): void
    {
        $spj = $this->s->spj();
        $fisik = $this->s->lengkapi($spj);
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertOk();
        $baru = Checklist::create(['grup' => 'mamin', 'kode' => 'baru', 'nama' => 'Dokumen baru', 'syarat' => '']);

        $this->aksi($spj, 'verifikasi', 'keuangan', ['fisik' => [...$fisik, $baru->id]])->assertStatus(422);
        $this->assertSame('diajukan', $spj->refresh()->status);
    }
}