<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Skenario;
use Tests\TestCase;

class PeringatanTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    private function daftar(string $peran): array
    {
        return $this->actingAs($this->s->user($peran))->getJson('/api/peringatan?tahun=2027')->assertOk()->json();
    }

    private function idSpj(string $peran): array
    {
        return collect($this->daftar($peran))->where('jenis', 'spj')->pluck('id')->all();
    }

    private function spjTimLain(array $ubah = []): int
    {
        $rekening = $this->s->rekening(10_000_000, 3);
        $kegiatan = $this->s->kegiatan(['estimasi' => [[$rekening->id, 1_000_000]]], 'pelaksana_lain');

        return $this->s->spj($ubah + ['kegiatan_id' => $kegiatan->id, 'pemilik_id' => $this->s->user('pelaksana_lain')->id])->id;
    }

    public function test_tiap_peran_melihat_tugas_bagiannya(): void
    {
        $draf = $this->s->spj()->id;
        $kembali = $this->s->spj(['status' => 'dikembalikan'])->id;
        $diajukan = $this->s->spj(['status' => 'diajukan'])->id;
        $terkirim = $this->s->spj(['status' => 'terkirim'])->id;
        $this->s->spj(['status' => 'selesai']);
        $lain = $this->spjTimLain();

        $this->assertSame([$draf, $kembali], $this->idSpj('pelaksana'));
        $this->assertSame([$diajukan, $terkirim], $this->idSpj('keuangan'));
        $this->assertSame([], $this->idSpj('keuangan_lain'));
        $this->assertSame([$draf, $kembali, $diajukan, $terkirim], $this->idSpj('ketua'));
        $this->assertSame([$lain], $this->idSpj('ketua_lain'));
        $this->assertSame([$draf, $kembali, $diajukan, $terkirim, $lain], $this->idSpj('koordinator'));
    }

    public function test_yang_paling_lama_menunggu_di_urutan_pertama(): void
    {
        $lama = $this->s->spj()->id;
        $this->travelTo('2027-03-11 09:00:00');
        $baru = $this->s->spj()->id;
        $this->travelTo('2027-03-15 09:00:00');

        $daftar = collect($this->daftar('pelaksana'))->where('jenis', 'spj')->values();

        $this->assertSame([$lama, $baru], $daftar->pluck('id')->all());
        $this->assertSame([5, 4], $daftar->pluck('hari')->all());
        $this->assertTrue($daftar[0]['giliran_saya']);
    }

    public function test_kegiatan_selesai_tanpa_spj_diingatkan(): void
    {
        $kegiatan = $this->s->kegiatan();
        $this->assertSame([], $this->daftar('pelaksana'));

        $this->travelTo('2027-03-15 09:00:00');
        $daftar = $this->daftar('pelaksana');

        $this->assertSame(['kegiatan', $kegiatan->id, 3], [$daftar[0]['jenis'], $daftar[0]['id'], $daftar[0]['hari']]);
        $this->assertSame([], $this->daftar('pelaksana_lain'));
    }
}
