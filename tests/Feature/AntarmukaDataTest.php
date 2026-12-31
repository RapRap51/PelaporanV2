<?php

namespace Tests\Feature;

use App\Models\Kegiatan;
use App\Models\Perjadin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\Skenario;
use Tests\TestCase;

/** Data yang dibutuhkan tampilan baru: kartu anggaran, tabel kegiatan, pop up perjalanan, unduh BKU terpilih. */
class AntarmukaDataTest extends TestCase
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

    public function test_dasbor_memuat_pagu_murni(): void
    {
        $this->s->rekening(10_000_000)->update(['pagu' => 12_000_000]);

        $this->sebagai()->getJson('/api/dasbor?tahun=2027')->assertJsonPath('rekening.0.pagu_murni', 10_000_000)->assertJsonPath('rekening.0.pagu', 12_000_000);
    }

    public function test_daftar_kegiatan_memuat_pelaksana_status_dan_hak(): void
    {
        $k = $this->s->kegiatan();

        $this->sebagai()->getJson('/api/kegiatan?tahun=2027')
            ->assertJsonPath('0.pembuat.nama', $this->s->user('pelaksana')->nama)
            ->assertJsonPath('0.status', 'direncanakan')->assertJsonPath('0.bisa_tutup', true);
        $this->assertSame(['id', 'nama'], array_keys($this->sebagai()->getJson('/api/kegiatan?tahun=2027')->json('0.pembuat')));
        $this->sebagai('pelaksana_lain')->getJson('/api/kegiatan?tahun=2027')->assertJsonPath('0.bisa_tutup', false);

        $this->s->spj(['kegiatan_id' => $k->id]);
        $this->sebagai()->getJson('/api/kegiatan?tahun=2027')->assertJsonPath('0.status', 'berjalan');

        $k->forceFill(['ditutup_at' => now()])->save();
        $this->sebagai()->getJson('/api/kegiatan?tahun=2027')->assertJsonPath('0.status', 'selesai')->assertJsonPath('0.bisa_tutup', false);
    }

    public function test_perjalanan_baru_sekaligus_mendaftarkan_kegiatan(): void
    {
        $r = $this->s->rekening(100_000_000);
        $data = $this->s->dataPerjadin(['kegiatan_id' => 0, 'rekening_id' => $r->id]);
        unset($data['kegiatan_id']);

        $id = $this->sebagai()->postJson('/api/perjadin', $data + ['kegiatan' => ['mendesak' => false]])->assertCreated()->json('id');

        $k = Kegiatan::sole();
        $this->assertSame(Perjadin::find($id)->kegiatan_id, $k->id);
        $this->assertSame(['perjadin', 'Monitoring rekaan', '2027-03-12', '2027-03-14'], [$k->jenis, $k->judul, $k->tgl_mulai->format('Y-m-d'), $k->tgl_selesai->format('Y-m-d')]);
        $this->assertSame([[$r->id, 4353888]], $k->estimasi->map(fn ($e) => [$e->rekening_id, (int) $e->estimasi])->all());
    }

    public function test_perjalanan_gagal_tidak_menyisakan_kegiatan(): void
    {
        $data = $this->s->dataPerjadin(['kegiatan_id' => 0, 'rekening_id' => $this->s->rekening(1_000_000)->id]);
        unset($data['kegiatan_id']);

        // Pagu tidak cukup untuk biaya perjalanan.
        $this->sebagai()->postJson('/api/perjadin', $data + ['kegiatan' => []])->assertStatus(422);
        $this->assertSame([0, 0], [Kegiatan::count(), Perjadin::count()]);
    }

    private function unduh(array $isi, string $peran = 'keuangan')
    {
        return $this->sebagai($peran)->postJson('/api/draft-bku/unduh', ['tahun' => 2027] + $isi);
    }

    public function test_hanya_baris_terpilih_yang_diunduh_dan_ditandai(): void
    {
        $a = $this->s->draftBku(['uraian' => 'Baris A']);
        $b = $this->s->draftBku(['uraian' => 'Baris B']);

        $r = $this->unduh(['ids' => [$b->id]])->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'bku');
        file_put_contents($path, $r->streamedContent());
        $ws = IOFactory::createReader('Xlsx')->load($path)->getSheetByName('BKU TAMPIL 2027');
        $this->assertSame(['Baris B', 'JUMLAH'], [$ws->getCell('K4')->getValue(), $ws->getCell('K5')->getValue()]);

        $this->assertNull($a->refresh()->diunduh_at);
        $this->assertNotNull($b->refresh()->diunduh_at);
        $this->sebagai('keuangan')->getJson('/api/draft-bku?tahun=2027')
            ->assertJsonPath('0.diunduh_at', null)->assertJsonPath('1.diunduh_nama', $this->s->user('keuangan')->nama)->assertJsonPath('1.berubah', false);
    }

    public function test_unduh_ulang_harus_disengaja(): void
    {
        $a = $this->s->draftBku();
        $this->unduh(['ids' => [$a->id]])->assertOk();

        $this->unduh(['ids' => [$a->id]])->assertStatus(422);
        $this->unduh(['ids' => [$a->id], 'ulang' => true])->assertOk();
    }

    public function test_unduh_tanpa_pilihan_atau_bukan_draft_bku_ditolak(): void
    {
        $this->unduh(['ids' => []])->assertStatus(422);
        $this->unduh(['ids' => [$this->s->spj()->id]])->assertStatus(422);
    }

    public function test_koreksi_setelah_diunduh_diberi_tanda(): void
    {
        $a = $this->s->draftBku();
        $this->unduh(['ids' => [$a->id]])->assertOk();
        $this->sebagai('keuangan')->postJson('/api/draft-bku/kirim', ['ids' => [$a->id]])->assertOk();
        $this->sebagai('keuangan')->postJson("/api/spj/{$a->id}/aksi", ['aksi' => 'koreksi', 'catatan' => 'x'])->assertOk();
        $alur = app(\App\Layanan\AlurSpj::class);
        $alur->jalankan($a->refresh(), 'ajukan', $this->s->user('pelaksana'));
        $alur->jalankan($a, 'verifikasi', $this->s->user('keuangan'), ['fisik' => $this->s->lengkapi($a)]);
        $alur->jalankan($a, 'validasi', $this->s->user('ketua'));

        $this->sebagai('keuangan')->getJson('/api/draft-bku?tahun=2027')->assertJsonPath('0.berubah', true);
    }
}
