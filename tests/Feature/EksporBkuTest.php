<?php

namespace Tests\Feature;

use App\Layanan\Anggaran;
use App\Layanan\EksporBku;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\Support\Skenario;
use Tests\TestCase;

class EksporBkuTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    private function unduh(int $tahun, int $bulan): Spreadsheet
    {
        $ids = app(\App\Layanan\DraftBku::class)->baris($tahun, $bulan)->pluck('id')->all();
        $isi = $this->actingAs($this->s->user('keuangan'))->postJson('/api/draft-bku/unduh', compact('tahun', 'bulan', 'ids'))->assertOk()->streamedContent();
        $path = tempnam(sys_get_temp_dir(), 'bku');
        file_put_contents($path, $isi);

        return IOFactory::createReader('Xlsx')->load($path);
    }

    /** @return array<string, mixed> judul kolom => nilai baris data pertama (baris 4). */
    private function barisPertama(Worksheet $ws): array
    {
        $hasil = [];
        foreach (EksporBku::KOLOM as $i => $judul) {
            $kolom = Coordinate::stringFromColumnIndex($i + 1);
            $this->assertSame($judul, $ws->getCell($kolom.'2')->getValue());
            $hasil[$judul] = $ws->getCell($kolom.'4')->getCalculatedValue();
        }

        return $hasil;
    }

    public function test_susunan_dan_isian(): void
    {
        $r = $this->s->rekening(10_000_000);
        $r->update(['kode' => '510204010001']);
        $this->s->draftBku(['rekening_id' => $r->id, 'jenis_belanja_id' => $this->s->jenis('perjadin')->id, 'nominal' => 450_000, 'tgl_lunas' => '2027-01-15']);

        $b = $this->barisPertama($this->unduh(2027, 1)->getSheetByName('BKU TAMPIL 2027'));

        $this->assertCount(54, EksporBku::KOLOM);
        $this->assertSame('510204010001', $b['KODE REKENING']);
        $this->assertSame('Januari', $b['Bulan']);
        $this->assertSame('1.02.01', $b['KEGIATAN']);
        $this->assertEmpty($b['No.']);
        $this->assertEmpty($b['No. Bukti']);
        $this->assertEmpty($b['PENERIMAAN']);
        $this->assertSame(450000, (int) $b['PENGELUARAN TRANSFER']);
        $this->assertEmpty($b['PENGELUARAN TUNAI']);
        $this->assertSame('empat ratus lima puluh ribu', $b['TERBILANG']);
        $this->assertSame('CV Rekaan', $b['PENERIMA']);
        $this->assertSame('4.1.8.1.02.01.510204010001', $b['UNTUK PENYERAPAN']);
        $this->assertTrue($b['CHECKLIST KETUA TIM']);
    }

    public function test_tunai_masuk_kolom_tunai(): void
    {
        $this->s->draftBku(['bayar' => 'TUNAI', 'nominal' => 1_250_000, 'tgl_lunas' => '2027-03-12']);
        $b = $this->barisPertama($this->unduh(2027, 3)->getSheetByName('BKU TAMPIL 2027'));

        $this->assertSame(1250000, (int) $b['PENGELUARAN TUNAI']);
        $this->assertEmpty($b['PENGELUARAN TRANSFER']);
    }

    public function test_kegiatan_desember_dibayar_januari(): void
    {
        $this->travelTo('2027-12-10 09:00:00');
        $r = $this->s->rekening(10_000_000);
        $k = $this->s->kegiatan(['tgl_mulai' => '2027-12-20', 'estimasi' => [[$r->id, 1_000_000]]]);
        $this->s->draftBku(['kegiatan_id' => $k->id, 'rekening_id' => $r->id, 'tgl_lunas' => '2028-01-05']);

        $b = $this->barisPertama($this->unduh(2027, 1)->getSheetByName('BKU TAMPIL 2027'));
        $this->assertSame('Januari', $b['Bulan']);
        $this->assertSame(500_000, app(Anggaran::class)->ringkas($r->id)['proses']);
    }

    public function test_uraian_diawali_tanda_sama_dengan(): void
    {
        $this->s->draftBku(['uraian' => '=1+1', 'tgl_lunas' => '2027-03-12']);
        $ws = $this->unduh(2027, 3)->getSheetByName('BKU TAMPIL 2027');

        $this->assertSame('=1+1', $ws->getCell('K4')->getValue());
        $this->assertSame('s', $ws->getCell('K4')->getDataType());
    }
}