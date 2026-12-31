<?php

namespace Tests\Feature;

use App\Models\Penerima;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class PenerimaImporTest extends TestCase
{
    use RefreshDatabase;

    private const ORANG = ['No.', 'Bulan', 'No BKU', 'Nama', 'NIK', 'NIP', 'Jabatan', 'Instansi', 'Pangkat/Gol.', 'NPWP', 'Nomor Telp', 'Nama Pemilik Rekening', 'Nama Bank', 'Nomor Rekening', 'Nama Cabang'];

    private const MAMIN_BKU = ['No.', 'Bulan', 'No BKU', 'Nama', 'NIK', 'Nama Usaha', 'NPWP', 'Nomor Telp', 'Nama Pemilik Rekening', 'Nama Bank', 'Nama Cabang'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->denganFungsi('admin')->create());
    }

    /** Berkas berbentuk sheet BKU: judul di baris 2, isian mulai baris 3. Semua data rekaan. */
    private function berkas(string $sheet, array $judul, array $baris): string
    {
        $wb = new Spreadsheet;
        $wb->getActiveSheet()->setTitle('BKU')->setCellValue('A1', 'lembar lain');
        $ws = $wb->createSheet()->setTitle($sheet);
        $ws->setCellValue('A1', 'DATA DIRI');
        $ws->fromArray($judul, null, 'A2');
        foreach ($baris as $i => $isi) {
            foreach ($judul as $k => $j) {
                if (isset($isi[$j])) {
                    $ws->getCell([$k + 1, $i + 3])->setValueExplicit($isi[$j], DataType::TYPE_STRING);
                }
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'pnr').'.xlsx';
        (new Xlsx($wb))->save($path);

        return $path;
    }

    private function unggah(string $path, string $kategori, bool $pratinjau = false)
    {
        return $this->post('/api/penerima/impor', [
            'berkas' => new UploadedFile($path, 'data.xlsx', null, null, true),
            'kategori' => $kategori, 'pratinjau' => $pratinjau ? '1' : '0',
        ], ['Accept' => 'application/json']);
    }

    private function orang(array $ubah = []): array
    {
        return $ubah + [
            'No.' => '1', 'Bulan' => 'Januari', 'Nama' => 'Budi Rekaan', 'NIK' => '3500000000000001', 'NIP' => '-',
            'Jabatan' => 'Narasumber', 'Instansi' => 'Instansi Rekaan', 'Nama Pemilik Rekening' => 'Budi Rekaan',
            'Nama Bank' => 'Bank Rekaan', 'Nomor Rekening' => '0012345', 'Nama Cabang' => 'Surabaya',
        ];
    }

    public function test_impor_perorangan_menyatukan_baris_ganda_lalu_memperbarui(): void
    {
        $path = $this->berkas('DATA ORANG', self::ORANG, [$this->orang(), $this->orang(['Bulan' => 'Februari', 'Nomor Telp' => '081200000000'])]);

        $this->unggah($path, 'orang', pratinjau: true)->assertOk()->assertJsonCount(1)->assertJsonPath('0.status', 'baru');
        $this->assertSame(0, Penerima::count());

        $this->unggah($path, 'orang')->assertOk();
        $p = Penerima::sole();
        $this->assertSame(
            ['Budi Rekaan', 'perorangan', null, '0012345', '081200000000', 'Surabaya', 'Narasumber'],
            [$p->nama, $p->jenis, $p->nip, $p->no_rekening, $p->telp, $p->cabang, $p->jabatan],
        );

        $this->unggah($path, 'orang')->assertOk()->assertJsonPath('0.status', 'tetap');
        $baru = $this->berkas('DATA ORANG', self::ORANG, [$this->orang(['Nomor Rekening' => '999'])]);
        $this->unggah($baru, 'orang')->assertOk()->assertJsonPath('0.status', 'berubah');
        $this->assertSame('999', Penerima::sole()->no_rekening);
    }

    public function test_pegawai_yang_sudah_ada_tidak_digandakan(): void
    {
        Penerima::create(['nama' => 'Budi Rekaan', 'jenis' => 'pegawai', 'nip' => '199001012010011001']);

        $this->unggah($this->berkas('DATA ORANG', self::ORANG, [$this->orang(['NIP' => '199001012010011001'])]), 'orang')->assertOk();

        $p = Penerima::sole();
        $this->assertSame(['pegawai', '3500000000000001'], [$p->jenis, $p->nik]);
    }

    public function test_perusahaan_memakai_nama_usaha_dan_tidak_menghapus_nomor_rekening(): void
    {
        Penerima::create(['nama' => 'Warung Rekaan', 'jenis' => 'penyedia', 'no_rekening' => '777']);
        $path = $this->berkas('DATA MAMIN', self::MAMIN_BKU, [[
            'Nama' => 'Siti Rekaan', 'Nama Usaha' => 'Warung Rekaan', 'Nama Bank' => 'Bank Rekaan',
        ]]);

        $this->unggah($path, 'perusahaan')->assertOk()->assertJsonPath('0.status', 'berubah');

        $p = Penerima::sole();
        $this->assertSame(['Warung Rekaan', 'Siti Rekaan', 'Bank Rekaan', '777'], [$p->nama, $p->nama_kontak, $p->bank, $p->no_rekening]);
    }

    public function test_satu_baris_salah_tidak_ada_yang_disimpan(): void
    {
        $path = $this->berkas('DATA ORANG', self::ORANG, [$this->orang(), ['NIK' => '3500000000000002']]);

        $this->unggah($path, 'orang')->assertOk()->assertJsonPath('1.status', 'salah')->assertJsonPath('1.baris', 4);
        $this->assertSame(0, Penerima::count());
    }

    public function test_judul_kolom_tidak_dikenal_ditolak(): void
    {
        $this->unggah($this->berkas('DATA ORANG', ['Kolom', 'Lain'], []), 'orang')->assertStatus(422);
    }

    public function test_template_kosong_bersusunan_sheet_bku(): void
    {
        foreach (['orang' => ['DATA ORANG', self::ORANG], 'perusahaan' => ['DATA MAMIN', ['No.', 'Bulan', 'No BKU', 'Nama', 'NIK', 'Nama Usaha', 'NPWP', 'Nomor Telp', 'Nama Pemilik Rekening', 'Nama Bank', 'Nomor Rekening', 'Nama Cabang']]] as $kategori => [$sheet, $judul]) {
            $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
            file_put_contents($path, $this->get("/api/penerima/template?kategori=$kategori")->assertOk()->streamedContent());
            $ws = IOFactory::load($path)->getSheetByName($sheet);

            $this->assertSame($judul, array_values(array_filter($ws->rangeToArray('A2:'.$ws->getHighestColumn().'2')[0])));
            $this->assertSame(2, $ws->getHighestDataRow());
            $this->unggah($path, $kategori)->assertOk()->assertExactJson([]);
        }
    }

    public function test_pelaksana_ditolak(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/penerima/template?kategori=orang')->assertStatus(403);
        $this->unggah($this->berkas('DATA ORANG', self::ORANG, []), 'orang')->assertStatus(403);
    }
}
