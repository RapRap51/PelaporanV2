<?php

namespace Tests\Feature;

use App\Layanan\Anggaran;
use App\Layanan\DraftBku;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\Skenario;
use Tests\TestCase;

class ImporBkuTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    /** Berkas rekaan dengan susunan seperti BKU: judul di baris 2, data mulai baris 4. */
    private function unggah(string $peran = 'admin', string $kode = '51020201 0003', array $tambahan = [])
    {
        $wb = new Spreadsheet;
        $ws = $wb->getActiveSheet()->setTitle('BKU TAMPIL 2025');
        $judul = array_fill(0, 15, null);
        foreach ([11 => 'PENERIMAAN', 3 => 'Bulan', 4 => 'No.', 5 => 'Tanggal Lunas Bayar', 7 => 'KODE REKENING', 10 => 'URAIAN', 14 => 'PENGELUARAN TRANSFER'] as $i => $j) {
            $judul[$i] = $j;
        }
        $data = array_fill(0, 15, null);
        foreach ([3 => 'Maret', 4 => 1, 5 => '18 Maret 2025', 7 => $kode, 10 => 'Honor uji', 14 => 750000] as $i => $v) {
            $data[$i] = $v;
        }
        $ws->fromArray($judul, null, 'A2');
        $ws->fromArray($data, null, 'A4');
        foreach ($tambahan as $i => $isi) {
            foreach ($isi as $kolom => $v) {
                $ws->setCellValue($kolom.($i + 5), $v);
            }
        }
        $wb->createSheet()->setTitle('DATA PERSEORANGAN')->fromArray([['NIK'], ['3578000000000001']]);

        $path = tempnam(sys_get_temp_dir(), 'bku').'.xlsx';
        (new Xlsx($wb))->save($path);

        return $this->actingAs($this->s->user($peran))->post(
            '/api/arsip-bku', ['berkas' => new UploadedFile($path, 'bku.xlsx', null, null, true)], ['Accept' => 'application/json'],
        );
    }

    public function test_hanya_admin(): void
    {
        $this->unggah('keuangan')->assertStatus(403);
        $this->unggah('koordinator')->assertStatus(403);
        $this->unggah('admin')->assertCreated()->assertJson(['tahun' => 2025, 'jumlah' => 1]);
    }

    public function test_impor_ulang_tidak_menggandakan(): void
    {
        $this->unggah()->assertCreated();
        $this->unggah()->assertCreated();
        $this->assertSame(1, DB::table('bku_arsip')->count());
        $this->getJson('/api/arsip-bku?tahun=2025')->assertOk()->assertJsonCount(1)->assertJsonPath('0.data.URAIAN', 'Honor uji');
    }

    public function test_arsip_tidak_memengaruhi_anggaran_dan_draft(): void
    {
        $r = $this->s->rekening(10_000_000, 1, 2025);
        $sebelum = app(Anggaran::class)->ringkas($r->id);
        $this->unggah()->assertCreated();

        $this->assertSame($sebelum, app(Anggaran::class)->ringkas($r->id));
        $this->assertCount(0, app(DraftBku::class)->baris(2025, null));
        $this->assertSame(0, DB::table('spj')->count());
    }

    public function test_tanggal_teks_dan_kode_berspasi_dirapikan(): void
    {
        $this->unggah()->assertCreated();
        $data = json_decode(DB::table('bku_arsip')->value('data'), true);

        $this->assertSame('2025-03-18', $data['Tanggal Lunas Bayar']);
        $this->assertSame('510202010003', $data['KODE REKENING']);
        $this->assertSame(750000, $data['PENGELUARAN TRANSFER']);
    }

    public function test_tanda_petik_pada_kode_dibuang(): void
    {
        foreach (["'510201010052", "510201010052'"] as $kode) {
            $this->unggah('admin', $kode)->assertCreated();
            $this->assertSame('510201010052', json_decode(DB::table('bku_arsip')->value('data'), true)['KODE REKENING']);
        }
    }

    public function test_baris_bernilai_tanpa_uraian_tetap_masuk(): void
    {
        $this->unggah('admin', '510202010003', [
            ['L' => 468000],                              // penerimaan tanpa uraian dan kode
            ['K' => 'JUMLAH', 'L' => 468000],             // baris jumlah berlabel
            ['L' => '=SUM(L4:L6)', 'O' => '=SUM(O4:O6)'], // baris jumlah tanpa label
            ['L' => 0, 'O' => 0],                         // baris kosong
        ])->assertCreated()->assertJson(['jumlah' => 2]);

        $data = json_decode(DB::table('bku_arsip')->where('baris', 5)->value('data'), true);
        $this->assertSame(468000, $data['PENERIMAAN']);
    }

    public function test_lembar_data_pribadi_tidak_dibaca(): void
    {
        $this->unggah()->assertCreated();
        $this->assertStringNotContainsString('3578000000000001', DB::table('bku_arsip')->pluck('data')->implode(''));
    }
}