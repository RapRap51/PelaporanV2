<?php

namespace Tests\Feature;

use App\Models\Rekening;
use App\Models\Tim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnggaranManualTest extends TestCase
{
    use RefreshDatabase;

    private Rekening $atk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->denganFungsi('koordinator')->create());
        $this->atk = Rekening::create([
            'tim_id' => Tim::first()->id, 'tahun' => 2027, 'kode' => '510201010024', 'kode_rka' => '5.1.02.01.001.00024',
            'nama' => 'ATK', 'pagu_murni' => 6789120, 'pagu' => 6789120,
        ]);
    }

    private function baru(array $ubah = [])
    {
        return $this->postJson('/api/rekening', $ubah + [
            'tim_id' => Tim::first()->id, 'tahun' => 2027, 'kode_rka' => '5.1.02.01.001.00027',
            'nama' => 'Materai', 'pagu' => 5000000, 'dasar' => 'P-APBD 2027',
        ]);
    }

    public function test_tambahan_papbd_manual(): void
    {
        $this->putJson("/api/rekening/{$this->atk->id}", ['pagu' => 7789120, 'dasar' => 'P-APBD 2027'])->assertOk();
        $this->assertSame(6789120, $this->atk->refresh()->pagu_murni);
        $this->assertSame(7789120, $this->atk->pagu);
        $this->getJson("/api/rekening/{$this->atk->id}/riwayat")->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.sumber', 'manual')->assertJsonPath('0.pagu_lama', 6789120);
    }

    public function test_rekening_baru_manual(): void
    {
        $id = $this->baru()->assertCreated()->json('id');
        $this->assertSame([0, 5000000], [Rekening::find($id)->pagu_murni, Rekening::find($id)->pagu]);
        $this->assertSame('510201010027', Rekening::find($id)->kode);
    }

    public function test_tanpa_dasar_ditolak(): void
    {
        $this->putJson("/api/rekening/{$this->atk->id}", ['pagu' => 1])->assertStatus(422);
        $this->baru(['dasar' => ''])->assertStatus(422);
    }

    public function test_rekening_ganda_ditolak(): void
    {
        $this->baru(['kode_rka' => '510201010024'])->assertStatus(422);
    }
}