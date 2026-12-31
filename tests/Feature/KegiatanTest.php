<?php

namespace Tests\Feature;

use App\Layanan\Anggaran;
use App\Models\Berkas;
use App\Models\Rekening;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Skenario;
use Tests\TestCase;

class KegiatanTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = new Skenario;
        $this->actingAs($this->s->user('pelaksana'));
    }

    private function ambil(Rekening $r, array $kunci): array
    {
        $angka = app(Anggaran::class)->ringkas($r->id);

        return array_map(fn ($k) => $angka[$k], $kunci);
    }

    private function daftar(array $ubah)
    {
        return $this->postJson('/api/kegiatan', $this->s->dataKegiatan($ubah));
    }

    public function test_estimasi_masuk_rencana(): void
    {
        $r = $this->s->rekening(10_000_000);
        $this->s->kegiatan(['estimasi' => [[$r->id, 4_000_000]]]);
        $this->assertSame([4_000_000, 6_000_000, 10_000_000], $this->ambil($r, ['rencana', 'sisa_tersedia', 'sisa_riil']));
    }

    public function test_estimasi_melebihi_sisa_ditolak(): void
    {
        $r = $this->s->rekening(10_000_000);
        $this->daftar(['estimasi' => [[$r->id, 4_000_000]]])->assertCreated();
        $this->daftar(['estimasi' => [[$r->id, 6_000_001]]])->assertStatus(422);
        $this->daftar(['estimasi' => [[$r->id, 6_000_000]]])->assertCreated();
    }

    public function test_tanggal_lewat_ditolak_kecuali_mendesak(): void
    {
        $this->daftar(['tgl_mulai' => '2027-03-09'])->assertStatus(422);
        $this->daftar(['tgl_mulai' => '2027-03-09', 'mendesak' => true])->assertStatus(422);
        $this->daftar(['tgl_mulai' => '2027-03-09', 'mendesak' => true, 'alasan' => 'Disposisi'])->assertStatus(422);
        $berkas = Berkas::create(['user_id' => $this->s->user('pelaksana')->id, 'nama' => 'd.pdf', 'mime' => 'application/pdf', 'ukuran' => 1, 'path' => 'x']);
        $this->daftar(['tgl_mulai' => '2027-03-09', 'mendesak' => true, 'alasan' => 'Disposisi', 'dasar_berkas_id' => $berkas->id])->assertCreated();
    }

    public function test_batas_tiga_hari_kerja(): void
    {
        $berkas = Berkas::create(['user_id' => $this->s->user('pelaksana')->id, 'nama' => 'd.pdf', 'mime' => 'application/pdf', 'ukuran' => 1, 'path' => 'x']);
        $isi = fn (string $tgl) => ['tgl_mulai' => $tgl, 'mendesak' => true, 'alasan' => 'Undangan', 'dasar_berkas_id' => $berkas->id];
        $this->daftar($isi('2027-03-05'))->assertCreated();
        $this->daftar($isi('2027-03-04'))->assertStatus(422);
    }

    public function test_tim_lain_boleh_memakai_pagu(): void
    {
        $r = $this->s->rekening(10_000_000, 1);
        $this->actingAs($this->s->user('pelaksana_lain'));
        $this->daftar(['estimasi' => [[$r->id, 1_000_000]]])->assertCreated()->assertJsonPath('tim_id', $this->s->tim(3));
    }

    public function test_koordinator_wajib_memilih_tim(): void
    {
        $this->actingAs($this->s->user('koordinator'));
        $this->daftar([])->assertStatus(422);
        $this->daftar(['tim_id' => $this->s->tim(2)])->assertCreated()->assertJsonPath('tim_id', $this->s->tim(2));
    }

    public function test_rekening_tahun_lain_ditolak(): void
    {
        $r = $this->s->rekening(10_000_000, 1, 2028);
        $this->daftar(['estimasi' => [[$r->id, 1_000_000]]])->assertStatus(422);
    }

    public function test_tutup_melepas_rencana(): void
    {
        $r = $this->s->rekening(10_000_000);
        $k = $this->s->kegiatan(['estimasi' => [[$r->id, 4_000_000]]]);

        $this->actingAs($this->s->user('pelaksana_lain'))->postJson("/api/kegiatan/{$k->id}/tutup")->assertStatus(403);
        $this->actingAs($this->s->user('ketua_lain'))->postJson("/api/kegiatan/{$k->id}/tutup")->assertStatus(403);
        $this->actingAs($this->s->user('ketua'))->postJson("/api/kegiatan/{$k->id}/tutup")->assertOk();
        $this->assertSame([0, 10_000_000], $this->ambil($r, ['rencana', 'sisa_tersedia']));
    }

    public function test_input_manual_memberi_peringatan(): void
    {
        $r = $this->s->rekening(10_000_000);
        $this->s->kegiatan(['estimasi' => [[$r->id, 4_000_000]]]);
        $this->actingAs($this->s->user('koordinator'));

        $this->putJson("/api/rekening/{$r->id}", ['pagu' => 5_000_000, 'dasar' => 'Geser'])->assertOk()->assertJsonMissingPath('peringatan');
        $this->putJson("/api/rekening/{$r->id}", ['pagu' => 1_000_000, 'dasar' => 'Geser'])->assertOk()->assertJsonStructure(['peringatan']);
    }

    public function test_pagu_turun_di_bawah_pemakaian(): void
    {
        $r = $this->s->rekening(10_000_000);
        $this->s->kegiatan(['estimasi' => [[$r->id, 4_000_000]]]);
        $r->update(['pagu' => 1_000_000]);

        $this->assertSame([-3_000_000], $this->ambil($r, ['sisa_tersedia']));
        $this->daftar(['estimasi' => [[$r->id, 1]]])->assertStatus(422);
        $this->getJson('/api/dasbor?tahun=2027')->assertOk()
            ->assertJsonPath('rekening.0.sisa_tersedia', -3_000_000)
            ->assertJsonPath('rekening.0.per_tim.0.rencana', 4_000_000);
    }
}