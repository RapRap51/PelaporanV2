<?php

namespace Tests\Feature;

use App\Layanan\EksporBku;
use App\Models\Rekening;
use App\Models\Spj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Skenario;
use Tests\TestCase;

class AturanLanjutanTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    private function aksi(Spj $spj, string $aksi, string $peran, array $data = [])
    {
        return $this->actingAs($this->s->user($peran))->postJson("/api/spj/{$spj->id}/aksi", ['aksi' => $aksi] + $data);
    }

    private function rekeningPerjadin(): Rekening
    {
        $r = $this->s->rekening(10_000_000);
        $r->update(['kode' => '510204010001', 'nama' => 'Belanja Perjalanan Dinas Biasa']);

        return $r;
    }

    public function test_nama_penerima_di_bku_tidak_berubah_setelah_diajukan(): void
    {
        $this->s->draftBku();
        $this->s->penerima()->update(['nama' => 'Nama Diganti']);

        $this->assertSame('CV Rekaan', app(EksporBku::class)->buat(2027, null)->getActiveSheet()->getCell('T4')->getValue());
    }

    public function test_nama_penerima_diperbarui_saat_diajukan_ulang(): void
    {
        $spj = $this->s->spj();
        $this->s->lengkapi($spj);
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertOk();
        $this->aksi($spj, 'kembalikan', 'keuangan', ['catatan' => 'salah eja'])->assertOk();
        $this->s->penerima()->update(['nama' => 'CV Rekaan Benar']);
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertOk();

        $this->assertSame('CV Rekaan Benar', $spj->refresh()->penerima_nama);
    }

    public function test_jenis_belanja_harus_sesuai_rekening(): void
    {
        $r = $this->rekeningPerjadin();
        $data = $this->s->dataSpj(['rekening_id' => $r->id, 'jenis_belanja_id' => $this->s->jenis('atk')->id]);
        $this->actingAs($this->s->user('pelaksana'))->postJson('/api/spj', $data)->assertStatus(422);

        $data['jenis_belanja_id'] = $this->s->jenis('perjadin')->id;
        $id = $this->postJson('/api/spj', $data)->assertCreated()->json('id');
        $this->putJson("/api/spj/$id", ['jenis_belanja_id' => $this->s->jenis('atk')->id])->assertStatus(422);
    }

    public function test_pasangan_salah_tidak_bisa_diajukan(): void
    {
        $r = $this->rekeningPerjadin();
        $spj = $this->s->spj(['rekening_id' => $r->id, 'jenis_belanja_id' => $this->s->jenis('atk')->id]);
        $this->s->lengkapi($spj);

        $this->aksi($spj, 'ajukan', 'pelaksana')->assertStatus(422);
    }

    public function test_rekening_di_luar_daftar_menerima_jenis_apa_pun(): void
    {
        $data = $this->s->dataSpj(['jenis_belanja_id' => $this->s->jenis('atk')->id]);
        $this->actingAs($this->s->user('pelaksana'))->postJson('/api/spj', $data)->assertCreated();
    }

    public function test_draf_tidak_bisa_diajukan_setelah_kegiatan_ditutup(): void
    {
        $spj = $this->s->spj();
        $this->s->lengkapi($spj);
        $this->actingAs($this->s->user('pelaksana'))->postJson("/api/kegiatan/{$spj->kegiatan_id}/tutup")->assertOk();

        $this->aksi($spj, 'ajukan', 'pelaksana')->assertStatus(422);
    }

    public function test_yang_dikembalikan_tetap_bisa_diajukan_setelah_ditutup(): void
    {
        $spj = $this->s->spj();
        $this->s->lengkapi($spj);
        $this->aksi($spj, 'ajukan', 'pelaksana')->assertOk();
        $this->actingAs($this->s->user('pelaksana'))->postJson("/api/kegiatan/{$spj->kegiatan_id}/tutup")->assertOk();
        $this->aksi($spj, 'kembalikan', 'keuangan', ['catatan' => 'perbaiki'])->assertOk();

        $this->aksi($spj, 'ajukan', 'pelaksana')->assertOk();
    }
}