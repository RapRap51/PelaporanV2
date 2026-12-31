<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Skenario;
use Tests\TestCase;

class KuitansiTest extends TestCase
{
    use RefreshDatabase;

    private const PEJABAT = [
        'unit_nama' => 'Biro Rekaan', 'kedudukan' => 'Surabaya',
        'ppk' => ['jabatan' => 'Pejabat Pembuat Komitmen', 'nama' => 'Nama Rekaan', 'nip' => '000000000000000001'],
        'bendahara' => ['jabatan' => 'Bendahara Pengeluaran Pembantu', 'nama' => 'Orang Rekaan', 'nip' => '000000000000000002'],
    ];

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    private function sebagai(string $peran)
    {
        return $this->actingAs($this->s->user($peran));
    }

    public function test_hanya_admin_mengubah_pejabat(): void
    {
        $this->sebagai('pelaksana')->putJson('/api/pengaturan/kuitansi', self::PEJABAT)->assertStatus(403);
        $this->sebagai('koordinator')->putJson('/api/pengaturan/kuitansi', self::PEJABAT)->assertStatus(403);
        $this->sebagai('admin')->putJson('/api/pengaturan/kuitansi', self::PEJABAT)->assertOk();
        $this->sebagai('pelaksana')->getJson('/api/pengaturan/kuitansi')->assertOk()->assertJson(self::PEJABAT);
    }

    public function test_isi_kuitansi(): void
    {
        $this->sebagai('admin')->putJson('/api/pengaturan/kuitansi', self::PEJABAT)->assertOk();
        $rekening = $this->s->rekening(10_000_000);
        $rekening->update(['kode' => '510204010001']);
        $spj = $this->s->spj([
            'rekening_id' => $rekening->id, 'jenis_belanja_id' => $this->s->jenis('perjadin')->id, 'nominal' => 1_250_000,
            'uraian' => 'Biaya perjalanan dinas', 'rincian' => ['tgl_a' => '2027-03-12', 'tgl_b' => '2027-03-13', 'rangka' => 'rapat rekaan'],
        ]);

        $this->sebagai('pelaksana')->getJson("/api/spj/{$spj->id}/kuitansi")->assertOk()
            ->assertJsonPath('tahun', 2027)
            ->assertJsonPath('nominal', 1_250_000)
            ->assertJsonPath('terbilang', 'Satu juta dua ratus lima puluh ribu rupiah')
            ->assertJsonPath('kode_serapan', '4.1.8.1.02.01.510204010001')
            ->assertJsonPath('untuk', 'Biaya perjalanan dinas 12 s.d. 13 Maret 2027 rapat rekaan a.n CV Rekaan')
            ->assertJsonPath('penerima.nama', 'CV Rekaan')
            ->assertJsonPath('tgl_lunas', '2027-03-12')
            ->assertJsonPath('pejabat.ppk.nama', 'Nama Rekaan');
    }

    public function test_draf_sampai_selesai(): void
    {
        foreach (['draf' => true, 'terkirim' => true, 'selesai' => false] as $status => $draf) {
            $spj = $this->s->spj(['status' => $status]);
            $this->sebagai('pelaksana')->getJson("/api/spj/{$spj->id}/kuitansi")->assertJsonPath('draf', $draf);
        }
    }

    public function test_pejabat_belum_diisi(): void
    {
        $spj = $this->s->spj();

        $this->sebagai('pelaksana')->getJson("/api/spj/{$spj->id}/kuitansi")->assertOk()->assertJsonPath('pejabat', null);
        $this->sebagai('pelaksana')->getJson('/api/pengaturan/kuitansi')->assertJsonPath('ppk', null);
        $this->sebagai('pelaksana')->getJson('/api/spj/abc/kuitansi')->assertStatus(404);
    }
}
