<?php

namespace Tests\Feature;

use App\Models\Berkas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BerkasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function unggah(string $nama, string $isi)
    {
        return $this->post('/api/berkas', ['berkas' => UploadedFile::fake()->createWithContent($nama, $isi)], ['Accept' => 'application/json']);
    }

    private function pdf(int $byte = 100): string
    {
        return str_pad("%PDF-1.4\n", $byte, ' ');
    }

    public function test_berkas_hanya_untuk_yang_login(): void
    {
        $this->actingAs(User::factory()->create());
        $id = $this->unggah('a.pdf', $this->pdf())->assertCreated()->json('id');

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->getJson("/api/berkas/$id")->assertStatus(401);
        $this->actingAs(User::factory()->create())->get("/api/berkas/$id")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_tipe_dan_ukuran_dibatasi(): void
    {
        $this->actingAs(User::factory()->create());
        $this->unggah('a.php', '<?php echo 1;')->assertStatus(422);
        $this->unggah('samaran.pdf', '<?php echo 1;')->assertStatus(422);
        $this->unggah('a.pdf', $this->pdf(301 * 1024))->assertStatus(422);
        $this->unggah('a.pdf', $this->pdf(300 * 1024))->assertCreated();
    }

    public function test_docx_dan_xlsx_diterima_zip_biasa_ditolak(): void
    {
        $this->actingAs(User::factory()->create());
        $zip = function (string $isi) {
            $path = tempnam(sys_get_temp_dir(), 'z');
            $z = new \ZipArchive;
            $z->open($path, \ZipArchive::OVERWRITE);
            $z->addFromString('[Content_Types].xml', '<Types/>');
            $z->addFromString($isi, '<x/>');
            $z->close();

            return file_get_contents($path);
        };

        $this->unggah('a.docx', $zip('word/document.xml'))->assertCreated();
        $this->unggah('a.xlsx', $zip('xl/workbook.xml'))->assertCreated();
        $this->unggah('a.docx', $zip('lain/isi.xml'))->assertStatus(422);
    }

    public function test_berkas_tidak_ada_di_folder_publik(): void
    {
        $this->actingAs(User::factory()->create());
        $path = Berkas::find($this->unggah('a.pdf', $this->pdf())->json('id'))->path;

        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
    }
}