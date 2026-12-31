<?php

namespace Tests\Feature;

use App\Models\Rekening;
use App\Models\Spj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\Skenario;
use Tests\TestCase;

class RakTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    private function isiRak(int $rekeningId, array $bulan, string $peran = 'koordinator')
    {
        return $this->actingAs($this->s->user($peran))->putJson("/api/rak/$rekeningId", ['bulan' => $bulan]);
    }

    /** RAK 100 rb per bulan untuk pagu 1,2 jt: semester I = semester II = 600 rb. */
    private function rekeningBerRak(): int
    {
        $id = $this->s->rekening(1_200_000)->id;
        $this->isiRak($id, array_fill(0, 12, 100_000))->assertOk();

        return $id;
    }

    private function ajukan(int $rekeningId, int $nominal, string $tglLunas)
    {
        $spj = $this->s->spj(['rekening_id' => $rekeningId, 'nominal' => $nominal, 'tgl_lunas' => $tglLunas]);
        $this->s->lengkapi($spj);

        return $this->actingAs($this->s->user('pelaksana'))->postJson("/api/spj/{$spj->id}/aksi", ['aksi' => 'ajukan']);
    }

    public function test_hanya_koordinator_dan_admin_yang_mengisi_dan_jumlahnya_harus_sama_dengan_pagu(): void
    {
        $id = $this->s->rekening(1_200_000)->id;

        $this->isiRak($id, array_fill(0, 12, 100_000), 'keuangan')->assertStatus(403);
        $this->isiRak($id, array_fill(0, 12, 100_000), 'pelaksana')->assertStatus(403);
        $this->isiRak($id, array_fill(0, 12, 90_000))->assertStatus(422);
        $this->isiRak($id, array_fill(0, 11, 100_000))->assertStatus(422);
        $this->isiRak($id, array_fill(0, 12, 100_000))->assertOk();

        $this->actingAs($this->s->user('pelaksana'))->getJson('/api/rak?tahun=2027')
            ->assertOk()->assertJsonPath('0.bulan.0', 100_000)->assertJsonPath('0.pagu', 1_200_000);
    }

    public function test_pengajuan_melebihi_rak_semester_satu_ditolak(): void
    {
        $id = $this->rekeningBerRak();

        $this->ajukan($id, 500_000, '2027-03-12')->assertOk();
        $respons = $this->ajukan($id, 100_001, '2027-06-30')->assertStatus(422);
        $this->assertStringContainsString('semester I', $respons->json('message'));
        $this->assertSame(1, Spj::where('status', 'diajukan')->count());
        $this->ajukan($id, 100_000, '2027-06-30')->assertOk();
    }

    public function test_sisa_semester_satu_terbawa_ke_semester_dua(): void
    {
        $id = $this->rekeningBerRak();
        $this->ajukan($id, 200_000, '2027-02-01')->assertOk();

        // Semester II: 600 rb sendiri ditambah sisa 400 rb.
        $this->ajukan($id, 1_000_000, '2027-07-01')->assertOk();
    }

    public function test_pagu_naik_tanpa_memperbarui_rak_tetap_dibatasi_rak(): void
    {
        $id = $this->rekeningBerRak();
        Rekening::whereKey($id)->update(['pagu' => 1_500_000]);

        $respons = $this->ajukan($id, 1_200_001, '2027-07-01')->assertStatus(422);
        $this->assertStringContainsString('Target Anggaran sampai semester II', $respons->json('message'));
    }

    public function test_rekening_tanpa_rak_tidak_dibatasi(): void
    {
        $id = $this->s->rekening(1_200_000)->id;

        $this->ajukan($id, 1_200_000, '2027-03-12')->assertOk();
    }

    public function test_pemakaian_per_bulan_dipisah_antara_proses_dan_realisasi(): void
    {
        $id = $this->rekeningBerRak();
        $this->s->spj(['rekening_id' => $id, 'nominal' => 70_000, 'tgl_lunas' => '2027-02-10', 'status' => 'selesai']);
        $this->s->spj(['rekening_id' => $id, 'nominal' => 30_000, 'tgl_lunas' => '2027-04-10', 'status' => 'diajukan']);
        $this->s->spj(['rekening_id' => $id, 'nominal' => 9_000, 'tgl_lunas' => '2027-04-10', 'status' => 'draf']);

        $this->actingAs($this->s->user('koordinator'))->getJson('/api/rak?tahun=2027')->assertOk()
            ->assertJsonPath('0.realisasi.1', 70_000)->assertJsonPath('0.proses.3', 30_000);
    }

    public function test_unduh_capaian_sementara(): void
    {
        $id = $this->rekeningBerRak();
        $this->s->spj(['rekening_id' => $id, 'nominal' => 70_000, 'tgl_lunas' => '2027-02-10', 'status' => 'selesai']);
        $this->s->spj(['rekening_id' => $id, 'nominal' => 30_000, 'tgl_lunas' => '2027-03-05', 'status' => 'diajukan']);
        $r = Rekening::find($id);

        $buka = function (string $alamat) {
            $path = tempnam(sys_get_temp_dir(), 'cap').'.xlsx';
            file_put_contents($path, $this->actingAs($this->s->user('pelaksana'))->get($alamat)->assertOk()->streamedContent());
            $wb = IOFactory::load($path);
            unlink($path);

            return $wb;
        };

        $wb = $buka('/api/rak/capaian?tahun=2027');
        $ws = $wb->getSheetByName('Capaian');
        $this->assertStringContainsString('s.d. Maret 2027', $ws->getCell('A2')->getValue());
        $this->assertSame($r->kode_rka, $ws->getCell('B5')->getValue());
        // Pagu, target s.d. Maret, realisasi, dalam proses, % realisasi, sisa target, sisa pagu.
        $this->assertEqualsWithDelta(
            [1_200_000, 300_000, 70_000, 30_000, 70_000 / 300_000, 200_000, 1_100_000],
            array_map(fn ($k) => $ws->getCell($k.'5')->getCalculatedValue(), range('D', 'J')),
            0.0001,
        );
        $this->assertSame('Jumlah', $ws->getCell('A6')->getValue());

        $bulanan = $wb->getSheetByName('Per Bulan');
        $this->assertSame(['Target', 'Realisasi', 'Dalam proses'], array_map(fn ($n) => $bulanan->getCell("D$n")->getValue(), [2, 3, 4]));
        $this->assertSame(70_000, (int) $bulanan->getCell('F3')->getValue());
        $this->assertSame(30_000, (int) $bulanan->getCell('G4')->getValue());

        // Saringan tim tanpa rekening: hanya judul dan baris jumlah.
        $kosong = $buka('/api/rak/capaian?tahun=2027&tim_id='.$this->s->tim(3))->getSheetByName('Capaian');
        $this->assertSame('Jumlah', $kosong->getCell('A5')->getValue());
    }

    public function test_templat_diisi_lalu_diunggah(): void
    {
        $r = $this->s->rekening(1_200_000);
        $this->actingAs($this->s->user('pelaksana'))->get('/api/rak/template?tahun=2027')->assertStatus(403);
        $isi = $this->actingAs($this->s->user('koordinator'))->get('/api/rak/template?tahun=2027')->assertOk()->streamedContent();

        $path = tempnam(sys_get_temp_dir(), 'rak').'.xlsx';
        file_put_contents($path, $isi);
        $wb = IOFactory::load($path);
        $ws = $wb->getSheet(0);
        $this->assertSame($r->kode_rka, $ws->getCell('C2')->getValue());
        $ws->fromArray(array_fill(0, 12, 100_000), null, 'F2');
        (new Xlsx($wb))->save($path);

        $this->actingAs($this->s->user('admin'))->get('/api/rak/template?tahun=2027')->assertOk();

        $unggah = fn (array $lain) => $this->actingAs($this->s->user('admin'))->post('/api/rak/impor', [
            'berkas' => new UploadedFile($path, 'rak.xlsx', null, null, true), 'tahun' => 2027,
        ] + $lain, ['Accept' => 'application/json']);

        $unggah(['pratinjau' => 1])->assertOk()->assertJsonPath('0.status', 'baru');
        $this->assertDatabaseCount('rak', 0);
        $unggah([])->assertOk();
        $this->assertDatabaseCount('rak', 12);

        // Satu baris salah: tidak ada yang berubah.
        $ws->setCellValue('F2', 100_001);
        (new Xlsx($wb))->save($path);
        $unggah([])->assertStatus(422)->assertJsonPath('baris.0.status', 'salah');
        $this->assertDatabaseHas('rak', ['rekening_id' => $r->id, 'bulan' => 1, 'nilai' => 100_000]);
        unlink($path);
    }
}
