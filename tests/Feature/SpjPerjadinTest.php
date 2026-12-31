<?php

namespace Tests\Feature;

use App\Layanan\AlurSpj;
use App\Layanan\EksporBku;
use App\Models\Perjadin;
use App\Models\Rekening;
use App\Models\Spj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Skenario;
use Tests\TestCase;

class SpjPerjadinTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    private const ISI = ['tgl_lunas' => '2027-03-15', 'bayar' => 'TRANSFER', 'metode' => 'GU'];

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

    private function buat(Perjadin $p)
    {
        return $this->sebagai()->postJson("/api/perjadin/{$p->id}/spj", self::ISI);
    }

    /** @return Spj[] urut peserta */
    private function spj(Perjadin $p): array
    {
        return $p->peserta()->get()->map(fn ($o) => Spj::find($o->spj_id))->all();
    }

    private function ubah(Perjadin $p, callable $ganti)
    {
        $data = $this->s->dataPerjadin(['kegiatan_id' => $p->kegiatan_id]);
        $ganti($data);

        return $this->sebagai()->putJson("/api/perjadin/{$p->id}", $data);
    }

    private function ajukan(Spj $spj): void
    {
        $this->s->lengkapi($spj);
        app(AlurSpj::class)->jalankan($spj, 'ajukan', $this->s->user('pelaksana'));
    }

    public function test_tanggal_lunas_boleh_diisi_belakangan(): void
    {
        $p = $this->s->perjadin();
        $tanpa = ['bayar' => 'TRANSFER', 'metode' => 'GU'];
        $this->sebagai()->postJson("/api/perjadin/{$p->id}/spj", $tanpa)->assertOk();

        [$a] = $this->spj($p);
        $this->assertNull($a->tgl_lunas);

        $this->sebagai()->putJson("/api/spj/{$a->id}", ['tgl_lunas' => '2027-03-16'])->assertOk();
        $this->sebagai()->postJson("/api/perjadin/{$p->id}/spj", $tanpa)->assertOk();

        /* Membuat ulang SPJ tidak boleh mengosongkan tanggal yang sudah diisi. */
        $this->assertSame('2027-03-16', $a->fresh()->tgl_lunas->format('Y-m-d'));
    }

    public function test_satu_spj_per_peserta(): void
    {
        $p = $this->s->perjadin();
        $this->buat($p)->assertOk()->assertJsonCount(2, 'spj')->assertJsonPath('dilewati', []);

        [$a, $b] = $this->spj($p);
        $this->assertSame([2733888, 1620000], [$a->nominal, $b->nominal]);
        $this->assertSame(['draf', 'draf'], [$a->status, $b->status]);
        $this->assertSame(['pegawai', '199001012010011001'], [$a->penerima->jenis, $a->penerima->nip]);
        $this->assertSame('Malang', $a->rincian['tempat']);
        $this->assertStringContainsString('selama 3 (tiga) hari', $a->uraian);
        $this->assertSame(['harian' => 1230000, 'transport' => 354888, 'tol' => 149000, 'inap' => 1000000], array_replace(['harian' => 0, 'transport' => 0, 'tol' => 0, 'inap' => 0], $a->komponen));
        $this->sebagai()->getJson("/api/spj/{$a->id}")->assertJsonPath('perjadin_id', $p->id);
        $this->sebagai()->getJson("/api/perjadin/{$p->id}")->assertJsonPath('peserta.0.spj_status', 'draf')->assertJsonPath('terkunci', false);
    }

    public function test_dua_kali_buat_tetap_dua_spj(): void
    {
        $p = $this->s->perjadin();
        $this->buat($p)->assertOk();
        $this->buat($p)->assertOk();

        $this->assertSame(2, Spj::count());
    }

    public function test_total_nol_dilewati(): void
    {
        $p = $this->s->perjadin(['tujuan' => 'Surabaya', 'tgl_kembali' => '2027-03-12']);

        $this->buat($p)->assertOk()->assertJsonCount(0, 'spj')->assertJsonCount(2, 'dilewati');
        $this->assertSame(0, Spj::count());
    }

    public function test_hanya_pembuat_yang_membuat_spj(): void
    {
        $p = $this->s->perjadin();

        $this->sebagai('pelaksana_lain')->postJson("/api/perjadin/{$p->id}/spj", self::ISI)->assertForbidden();
    }

    public function test_ubah_nominal_lewat_spj_ditolak(): void
    {
        $p = $this->s->perjadin();
        $this->buat($p);
        [$a] = $this->spj($p);

        foreach (['nominal' => 1, 'rekening_id' => $a->rekening_id, 'jenis_belanja_id' => $a->jenis_belanja_id, 'rincian' => ['tempat' => 'X'], 'penerima_id' => $a->penerima_id] as $kolom => $nilai) {
            $this->sebagai()->putJson("/api/spj/{$a->id}", [$kolom => $nilai])->assertStatus(422);
        }
        $this->assertSame(2733888, $a->refresh()->nominal);
        $this->sebagai()->putJson("/api/spj/{$a->id}", ['tgl_lunas' => '2027-03-16'])->assertOk();
    }

    public function test_ubah_perjalanan_menyesuaikan_spj_draf(): void
    {
        $p = $this->s->perjadin();
        $this->buat($p);
        [$a, $b] = $this->spj($p);

        $this->ubah($p, function (&$d) {
            $d['peserta'][0]['hotel_harga'] = 600_000;
            unset($d['peserta'][1]);
        })->assertOk();

        $this->assertSame(2933888, $a->refresh()->nominal);
        $this->assertSame(1200000, $a->komponen['inap']);
        $this->assertSame('batal', $b->refresh()->status);
    }

    public function test_terkunci_setelah_diajukan(): void
    {
        $p = $this->s->perjadin();
        $this->buat($p);
        [$a, $b] = $this->spj($p);
        $this->ajukan($a);

        $this->sebagai()->getJson("/api/perjadin/{$p->id}")->assertJsonPath('terkunci', true);
        $this->ubah($p, fn (&$d) => $d['tujuan'] = 'Gresik')->assertStatus(422);
        $this->ubah($p, fn (&$d) => $d['peserta'][0]['hotel_harga'] = 600_000)->assertStatus(422);
        $this->ubah($p, function (&$d) {
            unset($d['peserta'][0]);
        })->assertStatus(422);
        $this->ubah($p, fn (&$d) => $d['peserta'][1]['menginap'] = true)->assertOk();

        $this->assertSame(2733888, $a->refresh()->nominal);
        $this->assertSame(1230000, $b->refresh()->nominal);
    }

    public function test_dikembalikan_tidak_boleh_melebihi_sisa(): void
    {
        $p = $this->s->perjadin();
        $this->buat($p);
        [$a] = $this->spj($p);
        $this->ajukan($a);
        app(AlurSpj::class)->jalankan($a, 'kembalikan', $this->s->user('keuangan'), ['catatan' => 'perbaiki']);
        // Sisakan pagu yang hanya cukup untuk nominal sekarang.
        Rekening::whereKey($a->rekening_id)->update(['pagu' => 2_800_000]);

        $this->ubah($p, fn (&$d) => $d['peserta'][0]['hotel_harga'] = 800_000)->assertStatus(422);
        $this->assertSame(2733888, $a->refresh()->nominal);
        $this->assertSame(500_000, $p->peserta()->first()->hotel_harga);
    }

    public function test_kolom_bku_per_komponen(): void
    {
        $p = $this->s->perjadin();
        $this->buat($p);
        [$a] = $this->spj($p);
        $fisik = $this->s->lengkapi($a);
        $alur = app(AlurSpj::class);
        $alur->jalankan($a, 'ajukan', $this->s->user('pelaksana'));
        $alur->jalankan($a, 'verifikasi', $this->s->user('keuangan'), ['fisik' => $fisik]);
        $alur->jalankan($a, 'validasi', $this->s->user('ketua'));
        $manual = $this->s->draftBku(['jenis_belanja_id' => $this->s->jenis('perjadin')->id, 'nominal' => 100_000, 'tgl_lunas' => '2027-03-20']);

        $ws = app(EksporBku::class)->buat(2027, null)->getActiveSheet();
        $this->assertSame([1230000, 354888, 149000, 1000000], array_map(fn ($k) => (int) $ws->getCell("{$k}4")->getValue(), ['AS', 'AT', 'AV', 'AW']));
        $this->assertSame(2733888, (int) $ws->getCell('O4')->getCalculatedValue());
        $this->assertSame($manual->nominal, (int) $ws->getCell('AS5')->getValue());
    }
}
