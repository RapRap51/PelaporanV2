<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Skenario;
use Tests\TestCase;

class TarifTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    private function sebagai(string $peran)
    {
        return $this->actingAs($this->s->user($peran));
    }

    private function harga(array $tarif, string $jenis): int
    {
        return collect($tarif['bbm'])->firstWhere('jenis', $jenis)['harga'];
    }

    public function test_tarif_bawaan(): void
    {
        $t = $this->sebagai('pelaksana')->getJson('/api/pengaturan/perjadin')->assertOk()->json();

        $this->assertSame(410_000, $t['harian']['luar']);
        $this->assertSame(850_000, $t['hotel']['C']);
        $this->assertSame(15_950, $this->harga($t, 'Pertamax (RON 92)'));
        $this->assertSame(89, $t['jarak']['Surabaya|Malang']);
    }

    public function test_berkas_tarif_tanpa_data_pegawai(): void
    {
        $isi = file_get_contents(database_path('data/tarif-perjadin.json'));

        $this->assertDoesNotMatchRegularExpression('/"(pegawai|pejabat|nip|nama)"/', $isi);
        $this->assertDoesNotMatchRegularExpression('/\d{18}/', $isi);
    }

    public function test_koordinator_mengubah_tarif(): void
    {
        $this->sebagai('koordinator')->putJson('/api/pengaturan/perjadin', [
            'bbm' => [['jenis' => 'Pertamax (RON 92)', 'harga' => 17_000]],
            'tol' => [['a' => 'Malang', 'b' => 'Surabaya', 'tarif' => 80_000]],
            'harian' => ['luar' => 450_000],
        ])->assertOk();

        $t = $this->sebagai('pelaksana')->getJson('/api/pengaturan/perjadin')->json();
        $this->assertSame(17_000, $this->harga($t, 'Pertamax (RON 92)'));
        $this->assertSame(10_000, $this->harga($t, 'Pertalite'));
        $this->assertSame(450_000, $t['harian']['luar']);
        $this->assertSame(160_000, $t['harian']['dalam8']);
        // Rute yang sama ditimpa, bukan digandakan.
        $rute = collect($t['tol'])->filter(fn ($r) => collect([$r['a'], $r['b']])->sort()->values()->all() === ['Malang', 'Surabaya']);
        $this->assertSame([80_000], $rute->pluck('tarif')->values()->all());
    }

    public function test_pelaksana_tidak_boleh_mengubah(): void
    {
        $this->sebagai('pelaksana')->putJson('/api/pengaturan/perjadin', ['harian' => ['luar' => 1]])->assertForbidden();
    }

    public function test_harga_negatif_ditolak(): void
    {
        $this->sebagai('koordinator')->putJson('/api/pengaturan/perjadin', ['harian' => ['luar' => -1]])->assertStatus(422);
        $this->sebagai('koordinator')->putJson('/api/pengaturan/perjadin', ['bbm' => [['jenis' => 'Pertalite', 'harga' => -5]]])->assertStatus(422);
        $this->sebagai('koordinator')->putJson('/api/pengaturan/perjadin', ['km_per_liter' => 0])->assertStatus(422);
    }
}
