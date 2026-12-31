<?php

namespace Tests\Feature;

use App\Layanan\Perjadin\Tarif;
use App\Models\Perjadin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Skenario;
use Tests\TestCase;

class PerjadinTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    private function sebagai(string $peran = 'pelaksana')
    {
        return $this->actingAs($this->s->user($peran));
    }

    public function test_simpan_menghitung_dan_menyalin_tarif(): void
    {
        $data = $this->s->dataPerjadin();
        $id = $this->sebagai()->postJson('/api/perjadin', $data)->assertCreated()
            ->assertJsonPath('hasil.total', 4353888)->assertJsonPath('jarak_km', 89)->assertJsonPath('tol', 149000)
            ->assertJsonPath('bbm_harga', 15950)->assertJsonPath('peserta.0.tingkat', 'C')->json('id');

        $this->assertSame(15950, collect(Perjadin::find($id)->tarif['bbm'])->firstWhere('jenis', 'Pertamax (RON 92)')['harga']);
        $this->sebagai('ketua')->getJson("/api/perjadin/$id")->assertOk()->assertJsonPath('bisa_ubah', false)->assertJsonPath('hasil.total', 4353888);
        $this->sebagai()->getJson("/api/perjadin?kegiatan={$data['kegiatan_id']}")->assertJsonPath('0.total', 4353888)->assertJsonPath('0.jumlah_peserta', 2);
    }

    public function test_tarif_berubah_angka_tetap(): void
    {
        $p = $this->s->perjadin();
        Tarif::simpan(['harian' => ['luar' => 500_000], 'bbm' => [['jenis' => 'Pertamax (RON 92)', 'harga' => 20_000]]]);

        $this->sebagai()->getJson("/api/perjadin/{$p->id}")->assertJsonPath('hasil.total', 4353888);
        // Menyimpan ulang tetap memakai salinan tarif perjalanan itu.
        $this->sebagai()->putJson("/api/perjadin/{$p->id}", $this->s->dataPerjadin(['kegiatan_id' => $p->kegiatan_id]))
            ->assertOk()->assertJsonPath('hasil.total', 4353888);
    }

    public function test_harga_per_perjalanan_bisa_diganti(): void
    {
        $this->sebagai()->postJson('/api/perjadin', $this->s->dataPerjadin(['bbm_harga' => 16_000, 'tol' => 100_000]))
            ->assertCreated()->assertJsonPath('hasil.peserta.0.bbm', 356000)->assertJsonPath('hasil.peserta.0.tol', 100000)
            ->assertJsonPath('standar.bbm_harga', 15950)->assertJsonPath('standar.tol', 149000);
    }

    public function test_pratinjau_tidak_menyimpan(): void
    {
        $data = $this->s->dataPerjadin();
        unset($data['maksud'], $data['dasar']);

        $this->sebagai()->postJson('/api/perjadin/hitung', $data)->assertOk()->assertJsonPath('hasil.total', 4353888);
        $this->assertSame(0, Perjadin::count());
    }

    public function test_isian_yang_ditolak(): void
    {
        $data = $this->s->dataPerjadin();
        $orang = $data['peserta'][0];
        $rapat = $this->s->kegiatan();
        $tahunLain = $this->s->rekening(1_000_000, 1, 2028);
        $ditutup = $this->s->kegiatan(['jenis' => 'perjadin']);
        $ditutup->forceFill(['ditutup_at' => now()])->save();
        $this->s->user('keuangan')->update(['tingkat' => null]);

        $tolak = [
            'bukan perjadin' => ['kegiatan_id' => $rapat->id],
            'kegiatan ditutup' => ['kegiatan_id' => $ditutup->id],
            'rekening tahun lain' => ['rekening_id' => $tahunLain->id],
            'tanggal terbalik' => ['tgl_kembali' => '2027-03-11'],
            'tanpa peserta' => ['peserta' => []],
            'peserta ganda' => ['peserta' => [$orang, $orang]],
            'tanpa tingkat' => ['peserta' => [['user_id' => $this->s->user('keuangan')->id, 'menginap' => false]]],
            'subsidi di plat merah' => ['bbm_jenis' => 'Pertalite'],
            'bensin belum dipilih' => ['bbm_jenis' => null],
            'jarak tidak diketahui' => ['tujuan' => 'Kota Rekaan'],
            'tanpa bukti tanpa uraian' => ['peserta' => [$orang + ['nyata' => ['tol' => ['nominal' => 1000, 'tanpa_bukti' => true]]]]],
        ];
        foreach ($tolak as $kasus => $ubah) {
            $this->assertSame(422, $this->sebagai()->postJson('/api/perjadin', array_merge($data, $ubah))->status(), $kasus);
        }
        $this->assertSame(0, Perjadin::count());
    }

    public function test_tujuan_di_luar_tabel_dengan_jarak_manual(): void
    {
        $this->sebagai()->postJson('/api/perjadin', $this->s->dataPerjadin(['tujuan' => 'Kota Rekaan', 'jarak_km' => 40]))
            ->assertCreated()->assertJsonPath('jarak_km', 40)->assertJsonPath('tol', 0);
    }

    public function test_hanya_pembuat_yang_mengubah(): void
    {
        $p = $this->s->perjadin();

        $this->sebagai('pelaksana_lain')->putJson("/api/perjadin/{$p->id}", $this->s->dataPerjadin(['kegiatan_id' => $p->kegiatan_id]))->assertForbidden();
    }

    public function test_daftar_pegawai_hanya_yang_bertingkat(): void
    {
        $this->s->dataPerjadin();

        $daftar = $this->sebagai()->getJson('/api/perjadin/pegawai')->assertOk()->json();
        $this->assertSame(['C', 'D'], collect($daftar)->pluck('tingkat')->sort()->values()->all());
        $this->assertArrayNotHasKey('nip', $daftar[0]);
    }
}
