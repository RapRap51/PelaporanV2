<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Skenario;
use Tests\TestCase;

class ApiTampilanTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_aksi_per_peran_dan_status(): void
    {
        $tabel = [
            'draf' => ['pelaksana' => ['ajukan', 'batal']],
            'diajukan' => ['keuangan' => ['verifikasi', 'kembalikan']],
            'terverifikasi' => ['ketua' => ['validasi', 'kembalikan']],
            'terkirim' => ['keuangan' => ['selesai', 'koreksi']],
        ];
        foreach ($tabel as $status => $hak) {
            $spj = $this->s->spj(['status' => $status]);
            foreach (['pelaksana', 'pelaksana_lain', 'keuangan', 'keuangan_lain', 'ketua', 'ketua_lain', 'admin'] as $peran) {
                $this->assertSame(
                    $hak[$peran] ?? [], $this->sebagai($peran)->getJson("/api/spj/{$spj->id}")->json('aksi'), "$status/$peran",
                );
            }
        }
    }

    public function test_detail_memuat_hak_ubah_dan_terima(): void
    {
        $spj = $this->s->spj();

        $this->sebagai('pelaksana')->getJson("/api/spj/{$spj->id}")
            ->assertJsonPath('bisa_ubah', true)->assertJsonPath('bisa_terima', ['pelaksana'])->assertJsonPath('pemilik.id', $spj->pemilik_id);
        $this->sebagai('keuangan')->getJson("/api/spj/{$spj->id}")->assertJsonPath('bisa_ubah', false)->assertJsonPath('bisa_terima', ['keuangan']);
    }

    public function test_antrean_tugas_per_peran(): void
    {
        $draf = $this->s->spj()->id;
        $diajukan = $this->s->spj(['status' => 'diajukan'])->id;
        $terverifikasi = $this->s->spj(['status' => 'terverifikasi'])->id;
        $draft = $this->s->spj(['status' => 'draft_bku'])->id;
        $this->s->spj(['status' => 'selesai']);
        $tugas = fn (string $peran) => collect($this->sebagai($peran)->getJson('/api/spj?tugas=1&tahun=2027')->json())->pluck('id')->sort()->values()->all();

        $this->assertSame([$draf], $tugas('pelaksana'));
        $this->assertSame([$diajukan, $draft], $tugas('keuangan'));
        $this->assertSame([$terverifikasi], $tugas('ketua'));
        $this->assertSame([], $tugas('pelaksana_lain'));
    }

    public function test_daftar_memuat_kegiatan_dan_pemilik_tanpa_nip(): void
    {
        $spj = $this->s->spj();
        $this->s->spj();

        $baris = $this->sebagai('keuangan')->getJson("/api/spj?kegiatan={$spj->kegiatan_id}")->assertJsonCount(1)->json('0');
        $this->assertSame('Rapat uji', $baris['kegiatan']['judul']);
        $this->assertSame(['id', 'nama'], array_keys($baris['pemilik']));
    }

    public function test_bku_memuat_aksi_per_peran(): void
    {
        $spj = $this->s->draftBku();
        $this->sebagai('keuangan')->postJson('/api/draft-bku/kirim', ['ids' => [$spj->id]])->assertOk();

        $this->sebagai('keuangan')->getJson('/api/draft-bku?tahun=2027')->assertJsonPath('0.aksi', ['selesai', 'koreksi'])->assertJsonPath('0.rekening.kode', $spj->rekening->kode);
        $this->sebagai('keuangan_lain')->getJson('/api/draft-bku?tahun=2027')->assertJsonPath('0.aksi', []);
    }

    public function test_saya_memuat_fungsi(): void
    {
        $this->sebagai('ketua')->getJson('/api/saya')
            ->assertJsonPath('fungsi', ['ketua_tim', 'pelaksana'])->assertJsonPath('tim_id', $this->s->tim(1));
    }

    public function test_rekening_memuat_jenis_boleh(): void
    {
        $this->s->rekening(1_000_000);
        $this->s->rekening(1_000_000)->update(['kode' => '510204010001']);

        $isi = collect($this->sebagai('pelaksana')->getJson('/api/rekening?tahun=2027')->json())->keyBy('kode');
        $this->assertSame(['perjadin'], $isi['510204010001']['jenis_boleh']);
        $this->assertNull($isi->first(fn ($r) => $r['kode'] !== '510204010001')['jenis_boleh']);
    }

    public function test_rekening_menandai_rekening_perjalanan_dinas(): void
    {
        $this->s->rekening(1_000_000)->update(['kode' => '510202010003']);
        $this->s->rekening(1_000_000)->update(['kode' => '510204010001']);
        $this->s->rekening(1_000_000)->update(['kode' => '510204010003']);

        $isi = collect($this->sebagai('pelaksana')->getJson('/api/rekening?tahun=2027')->json())->keyBy('kode');
        $this->assertFalse($isi['510202010003']['perjalanan']);
        $this->assertTrue($isi['510204010001']['perjalanan']);
        $this->assertTrue($isi['510204010003']['perjalanan']);
    }

    public function test_daftar_kegiatan_memuat_total_spj_tanpa_yang_batal(): void
    {
        $spj = $this->s->spj(['nominal' => 250_000]);
        $this->s->spj(['nominal' => 999_000, 'status' => 'batal'])->update(['kegiatan_id' => $spj->kegiatan_id]);

        $baris = collect($this->sebagai('pelaksana')->getJson('/api/kegiatan?tahun=2027')->assertOk()->json())->firstWhere('id', $spj->kegiatan_id);

        $this->assertSame(250_000, $baris['total_spj']);
    }

    public function test_tim_butuh_login_dan_kegiatan_memuat_hak_tutup(): void
    {
        $this->getJson('/api/tim')->assertStatus(401);
        $this->sebagai('pelaksana')->getJson('/api/tim')->assertOk()->assertJsonCount(3);

        $k = $this->s->kegiatan();
        $this->sebagai('pelaksana')->getJson("/api/kegiatan/{$k->id}")->assertJsonPath('bisa_tutup', true);
        $this->sebagai('pelaksana_lain')->getJson("/api/kegiatan/{$k->id}")->assertJsonPath('bisa_tutup', false);
    }
}