<?php

namespace Tests\Feature;

use App\Models\Rekening;
use App\Models\Tim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class AnggaranImporTest extends TestCase
{
    use RefreshDatabase;

    private const SUB = '4.01.08.1.02.0001';

    private const JUDUL = ['Kode Sub Kegiatan', 'Sub Kegiatan', 'Kode Akun', 'Akun', 'Total Harga Murni (Rp)', 'Total Harga (Rp)'];

    private const ATK = '5.1.02.01.001.00024';

    private const KERTAS = '5.1.02.01.001.00025';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->denganFungsi('admin')->create();
        $this->actingAs($this->admin);
    }

    private function unggah(string $path, array $ubah = [])
    {
        return $this->post('/api/anggaran/impor', $ubah + [
            'berkas' => new UploadedFile($path, 'sipd.xlsx', null, null, true),
            'tahun' => 2027, 'jenis' => 'murni', 'dasar' => 'DPA 2027',
        ], ['Accept' => 'application/json']);
    }

    private function sipd(): string
    {
        return base_path('tests/fixtures/sipd_2027.xlsx');
    }

    private function totalSub(string $sub): int
    {
        return (int) Rekening::where('tim_id', Tim::firstWhere('kode_sub', $sub)->id)->sum('pagu');
    }

    /** Membuat rekap SIPD kecil dari baris [sub, kode akun, nama akun, total harga]; teks tetap ditulis sebagai teks. */
    private function berkas(array $baris, array $judul = self::JUDUL): string
    {
        $wb = new Spreadsheet;
        $ws = $wb->getActiveSheet();
        $ws->setCellValue('A3', 'TAHUN ANGGARAN 2027');
        $ws->fromArray($judul, null, 'A5');
        foreach ($baris as $i => $b) {
            foreach (['A', 'C', 'D', 'F'] as $k => $kolom) {
                if ($b[$k] !== null) {
                    $ws->setCellValueExplicit($kolom.($i + 6), $b[$k], is_int($b[$k]) || is_float($b[$k]) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                }
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'sipd').'.xlsx';
        (new Xlsx($wb))->save($path);

        return $path;
    }

    public function test_rekap_sipd_masuk_utuh(): void
    {
        $this->unggah($this->sipd())->assertOk()->assertJsonCount(23);

        $this->assertSame(23, Rekening::where('tahun', 2027)->count());
        $this->assertSame(1033737822, (int) Rekening::where('tahun', 2027)->sum('pagu'));
        $this->assertSame(1033737822, (int) Rekening::where('tahun', 2027)->sum('pagu_murni'));
        $this->assertSame(198760148, $this->totalSub(self::SUB));
        $this->assertSame(298291710, $this->totalSub('4.01.08.1.02.0002'));
        $this->assertDatabaseHas('rekening', ['kode' => '510204010001', 'kode_rka' => '5.1.02.04.001.00001']);
    }

    public function test_baris_rinci_dijumlahkan_dan_kosong_dihitung_nol(): void
    {
        $this->unggah($this->berkas([
            [self::SUB, self::ATK, 'ATK', 579100],
            [self::SUB, self::KERTAS, 'Kertas', 1000],
            [self::SUB, self::ATK, 'ATK', 20900],
            [self::SUB, self::ATK, 'ATK', null],
        ]))->assertOk()->assertJsonCount(2)->assertJsonPath('0.pagu_baru', 600000)->assertJsonPath('0.baris', 6);

        $this->assertSame(601000, (int) Rekening::sum('pagu'));
    }

    public function test_impor_ulang_tidak_mengubah_apa_pun(): void
    {
        $this->unggah($this->sipd())->assertOk();

        $status = array_column($this->unggah($this->sipd())->assertOk()->json(), 'status');
        $this->assertSame(['tetap'], array_values(array_unique($status)));
    }

    public function test_pratinjau_tidak_menyimpan(): void
    {
        $this->unggah($this->sipd(), ['pratinjau' => 1])->assertOk()->assertJsonCount(23)->assertJsonPath('0.status', 'baru');

        $this->assertSame(0, Rekening::count());
        $this->assertSame(0, DB::table('anggaran_riwayat')->count());
    }

    public function test_satu_baris_salah_membatalkan_seluruhnya(): void
    {
        $sah = [self::SUB, self::ATK, 'ATK', 1000];
        foreach ([
            [self::SUB, self::KERTAS, 'Kertas', '1.500.000'],
            [self::SUB, self::KERTAS, 'Kertas', -1],
            [self::SUB, self::KERTAS, 'Kertas', 10.5],
            ['4.01.08.1.02.0009', self::KERTAS, 'Kertas', 1000],
            [self::SUB, '5.1.02', 'Kertas', 1000],
            [self::SUB, null, 'Kertas', 1000],
            [self::SUB, self::KERTAS, null, 1000],
        ] as $salah) {
            $this->unggah($this->berkas([$sah, $salah]))->assertStatus(422)->assertJsonPath('baris.1.status', 'salah')->assertJsonPath('baris.1.baris', 7);
        }
        $this->assertSame(0, Rekening::count());
    }

    public function test_rekening_yang_tidak_ada_di_berkas_dilaporkan_dan_tidak_diubah(): void
    {
        $this->unggah($this->berkas([[self::SUB, self::ATK, 'ATK', 1000], [self::SUB, self::KERTAS, 'Kertas', 2000]]))->assertOk();

        $this->unggah($this->berkas([[self::SUB, self::ATK, 'ATK', 1500]]), ['jenis' => 'perubahan', 'dasar' => 'P-APBD 2027'])
            ->assertOk()->assertJsonPath('0.status', 'berubah')->assertJsonPath('0.pagu_lama', 1000)
            ->assertJsonPath('1.status', 'tidak_di_berkas')->assertJsonPath('1.pagu_lama', 2000);

        $this->assertSame(3500, (int) Rekening::sum('pagu'));
        $this->assertSame(3000, (int) Rekening::sum('pagu_murni'));
    }

    public function test_tahun_berkas_harus_sama(): void
    {
        $this->unggah($this->sipd(), ['tahun' => 2028])->assertStatus(422)->assertJsonPath('message', 'Berkas ini untuk tahun anggaran 2027, bukan 2028.');
        $this->assertSame(0, Rekening::count());
    }

    public function test_berkas_tanpa_kolom_sipd_ditolak(): void
    {
        $this->unggah($this->berkas([], ['Sub Kegiatan', 'Kode Rekening', 'Nama Rekening', 'Pagu (Rp)']))->assertStatus(422);
        $this->assertSame(0, Rekening::count());
    }

    private function unduhTemplate(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        file_put_contents($path, $this->get('/api/anggaran/template?tahun=2027')->assertOk()->streamedContent());

        return $path;
    }

    public function test_template_berbentuk_tarikan_sipd_dan_bisa_diimpor_kembali(): void
    {
        $this->unggah($this->sipd())->assertOk();
        $path = $this->unduhTemplate();

        $ws = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getSheet(0);
        $judul = $ws->rangeToArray('A5:AC5')[0];
        $this->assertSame(
            ['Kode Urusan', 'Kode Sub Kegiatan', 'Kode Akun', 'Akun', 'Total Harga Murni (Rp)', 'Total Harga (Rp)'],
            [$judul[0], $judul[8], $judul[14], $judul[15], $judul[25], $judul[28]],
        );
        $this->assertSame('TAHUN ANGGARAN 2027', $ws->getCell('A3')->getValue());
        $this->assertSame(self::SUB, $ws->getCell('I6')->getValue());

        $status = array_column($this->unggah($path, ['jenis' => 'perubahan'])->assertOk()->json(), 'status');
        $this->assertCount(23, $status);
        $this->assertSame(['tetap'], array_values(array_unique($status)));
    }

    public function test_pelaksana_ditolak(): void
    {
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/anggaran/template?tahun=2027')->assertStatus(403);
        $this->unggah($this->sipd())->assertStatus(403);
    }

    public function test_perintah_pengisian_awal(): void
    {
        $this->artisan('sikeu:impor-anggaran', ['berkas' => $this->sipd(), 'tahun' => 2027])->assertSuccessful();
        $this->assertSame(1033737822, (int) Rekening::sum('pagu'));
    }
}
