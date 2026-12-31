<?php

namespace Tests\Feature;

use App\Layanan\EksporBku;
use App\Layanan\Tanggal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Skenario;
use Tests\TestCase;

class UraianTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    private function buat(array $ubah)
    {
        return $this->actingAs($this->s->user('pelaksana'))->postJson('/api/spj', $this->s->dataSpj($ubah))->assertCreated();
    }

    public function test_rentang_tanggal(): void
    {
        $r = fn ($a, $b) => Tanggal::rentang(CarbonImmutable::parse($a), CarbonImmutable::parse($b));

        $this->assertSame('12 Maret 2027', $r('2027-03-12', '2027-03-12'));
        $this->assertSame('12 s.d. 13 Maret 2027', $r('2027-03-12', '2027-03-13'));
        $this->assertSame('30 Maret s.d. 1 April 2027', $r('2027-03-30', '2027-04-01'));
        $this->assertSame('31 Desember 2027 s.d. 2 Januari 2028', $r('2027-12-31', '2028-01-02'));
    }

    public function test_uraian_kosong_disusun_dari_templat(): void
    {
        $this->buat(['uraian' => ''])->assertJsonPath('uraian', 'Belanja makanan dan minuman Rapat uji tanggal 12 Maret 2027');
    }

    public function test_perjadin_memakai_tujuan_dan_lama(): void
    {
        $this->buat([
            'uraian' => null, 'jenis_belanja_id' => $this->s->jenis('perjadin')->id,
            'rincian' => ['tempat' => 'Malang', 'tgl_a' => '2027-03-12', 'tgl_b' => '2027-03-13'],
        ])->assertJsonPath('uraian', 'Biaya perjalanan dinas ke Malang selama 2 (dua) hari pada tanggal 12 s.d. 13 Maret 2027');
    }

    public function test_perjadin_tanpa_tujuan_memakai_templat_umum(): void
    {
        $this->buat(['uraian' => '', 'jenis_belanja_id' => $this->s->jenis('perjadin')->id])
            ->assertJsonPath('uraian', 'Perjalanan dinas untuk Rapat uji tanggal 12 Maret 2027');
    }

    public function test_isian_sendiri_dipertahankan_dan_yang_dikosongkan_disusun_ulang(): void
    {
        $id = $this->buat(['uraian' => 'Kalimat saya'])->assertJsonPath('uraian', 'Kalimat saya')->json('id');

        $this->putJson("/api/spj/$id", ['uraian' => '', 'jenis_belanja_id' => $this->s->jenis('atk')->id])
            ->assertOk()->assertJsonPath('uraian', 'Pembelian alat tulis kantor untuk Rapat uji tanggal 12 Maret 2027');
    }

    public function test_untuk_kuitansi_tidak_mengulang_tanggal(): void
    {
        $this->s->draftBku([
            'jenis_belanja_id' => $this->s->jenis('perjadin')->id,
            'uraian' => 'Biaya perjalanan dinas ke Malang selama 1 (satu) hari pada tanggal 12 Maret 2027',
            'rincian' => ['tempat' => 'Malang', 'tgl_a' => '2027-03-12'],
        ]);
        $teks = app(EksporBku::class)->buat(2027, null)->getActiveSheet()->getCell('AZ4')->getValue();

        $this->assertSame(1, substr_count($teks, 'Maret 2027'), $teks);
    }

    public function test_untuk_kuitansi_tidak_mengulang_nama_penerima(): void
    {
        $spj = $this->s->spj();
        $spj->penerima_nama = 'Ratih Rekaan';
        $spj->uraian = 'Biaya rapat a.n Ratih Rekaan';
        $this->assertSame(1, substr_count(EksporBku::untukKuitansi($spj), 'Ratih Rekaan'));

        $spj->uraian = 'Biaya rapat A.N. ratih  rekaan';
        $this->assertSame('Biaya rapat A.N. ratih  rekaan', EksporBku::untukKuitansi($spj));

        $spj->uraian = 'Biaya rapat';
        $this->assertStringEndsWith('a.n Ratih Rekaan', EksporBku::untukKuitansi($spj));
    }

    public function test_hanya_koordinator_mengubah_templat(): void
    {
        $id = $this->s->jenis()->id;
        $data = ['templat_uraian' => 'Konsumsi {judul}'];

        $this->actingAs($this->s->user('keuangan'))->putJson("/api/jenis/$id", $data)->assertStatus(403);
        $this->actingAs($this->s->user('koordinator'))->putJson("/api/jenis/$id", $data)->assertOk();
        $this->assertNotNull($this->s->jenis()->verifikator_id);
        $this->buat(['uraian' => ''])->assertJsonPath('uraian', 'Konsumsi Rapat uji');
    }
}