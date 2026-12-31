<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Skenario;
use Tests\TestCase;

class DokumenPerjadinTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
        DB::table('pengaturan')->insert(['kunci' => 'kuitansi', 'nilai' => json_encode([
            'unit_nama' => 'Biro Rekaan', 'kedudukan' => 'Surabaya',
            'ppk' => ['jabatan' => 'PPK', 'nama' => 'Pejabat Rekaan', 'nip' => '000000000000000001'],
            'bendahara' => ['jabatan' => 'Bendahara', 'nama' => 'Orang Rekaan', 'nip' => '000000000000000002'],
        ])]);
    }

    private function sebagai(string $peran = 'pelaksana')
    {
        return $this->actingAs($this->s->user($peran));
    }

    public function test_data_cetak(): void
    {
        $data = $this->s->dataPerjadin();
        // Tol tanpa bukti dihitung; BBM berstruk tidak masuk daftar riil; hotel dipotong standar tingkat C.
        $data['peserta'][0]['hotel_harga'] = 500_000;
        $data['peserta'][0]['nyata'] = [
            'tol' => ['nominal' => 149_000, 'tanpa_bukti' => true, 'uraian' => 'Struk tidak tercetak'],
            'bbm' => ['nominal' => 354_888],
        ];
        $id = $this->sebagai()->postJson('/api/perjadin', $data)->json('id');

        $d = $this->sebagai('ketua')->getJson("/api/perjadin/$id/dokumen")->assertOk()->json();
        $this->assertSame(['Biro Rekaan', 'Surabaya', 'Pejabat Rekaan', 'Orang Rekaan'], [$d['unit'], $d['kedudukan'], $d['ppk']['nama'], $d['bendahara']['nama']]);
        $a = $d['peserta'][0];
        $this->assertSame([2733888, 'C', '199001012010011001', false], [$a['biaya']['total'], $a['tingkat'], $a['nip'], $a['ada_spj']]);
        $this->assertSame('Dua juta tujuh ratus tiga puluh tiga ribu delapan ratus delapan puluh delapan rupiah', $a['terbilang']);
        $this->assertSame([['komponen' => 'tol', 'uraian' => 'Struk tidak tercetak', 'nominal' => 149_000]], $a['riil']);
        $this->assertSame([], $d['peserta'][1]['riil']);
        $this->assertSame([2, false, 30], [$d['peserta'][1]['malam'], $d['peserta'][1]['menginap'], $d['lumpsum_persen']]);
    }

    public function test_lumpsum_tidak_masuk_daftar_riil(): void
    {
        $data = $this->s->dataPerjadin();
        $data['peserta'][1]['nyata'] = ['inap' => ['nominal' => 500_000, 'tanpa_bukti' => true, 'uraian' => 'Salah isi']];
        $id = $this->sebagai()->postJson('/api/perjadin', $data)->assertCreated()->json('id');

        $this->sebagai()->getJson("/api/perjadin/$id/dokumen")->assertJsonPath('peserta.1.menginap', false)->assertJsonPath('peserta.1.riil', []);
    }

    public function test_ada_spj_sesudah_dibuat(): void
    {
        $p = $this->s->perjadin();
        $this->sebagai()->postJson("/api/perjadin/{$p->id}/spj", ['tgl_lunas' => '2027-03-15', 'bayar' => 'TRANSFER', 'metode' => 'GU'])->assertOk();

        $this->sebagai()->getJson("/api/perjadin/{$p->id}/dokumen")->assertJsonPath('peserta.0.ada_spj', true)->assertJsonPath('peserta.1.ada_spj', true);
    }
}
