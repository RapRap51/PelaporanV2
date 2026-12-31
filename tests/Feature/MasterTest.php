<?php

namespace Tests\Feature;

use App\Models\Checklist;
use App\Models\JenisBelanja;
use App\Models\User;
use Database\Seeders\JenisBelanjaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterTest extends TestCase
{
    use RefreshDatabase;

    private function jenis(string $kode): JenisBelanja
    {
        return JenisBelanja::firstWhere('kode', $kode);
    }

    public function test_isian_awal_verifikator(): void
    {
        foreach (['verifikator.satu', 'verifikator.dua', 'verifikator.tiga'] as $u) {
            User::factory()->denganFungsi('keuangan')->create(['username' => $u]);
        }
        $this->seed(JenisBelanjaSeeder::class);
        $this->seed(JenisBelanjaSeeder::class);

        $this->assertSame(17, JenisBelanja::count());
        $this->assertSame('verifikator.satu', $this->jenis('perjadin')->verifikator->username);
        $this->assertSame('verifikator.dua', $this->jenis('mamin')->verifikator->username);
        $this->assertSame('verifikator.tiga', $this->jenis('lisensi')->verifikator->username);
        $this->assertNull($this->jenis('gaji_pppk')->verifikator_id);
    }

    public function test_koordinator_mengatur_verifikator(): void
    {
        $this->seed(JenisBelanjaSeeder::class);
        $uang = User::factory()->denganFungsi('keuangan')->create();
        $url = '/api/jenis/'.$this->jenis('mamin')->id;

        $this->actingAs($uang)->putJson($url, ['verifikator_id' => $uang->id])->assertStatus(403);
        $this->actingAs(User::factory()->denganFungsi('koordinator')->create());
        $this->putJson($url, ['verifikator_id' => User::factory()->create()->id])->assertStatus(422);
        $this->putJson($url, ['verifikator_id' => $uang->id])->assertOk();
        $this->assertSame($uang->id, $this->jenis('mamin')->verifikator_id);
        $this->getJson('/api/jenis')->assertOk()->assertJsonCount(17);
    }

    public function test_checklist_mamin_epurchasing(): void
    {
        $this->seed(JenisBelanjaSeeder::class);
        $kode = fn (bool $ep, string $jenis = 'mamin') => Checklist::berlaku($this->jenis($jenis), $ep, 'GU')->pluck('kode')->all();

        $this->assertContains('pesanan', $kode(true));
        $this->assertNotContains('pesanan', $kode(false));
        $this->assertContains('kw_mamin', $kode(false));
        $this->assertNotContains('kw_kasar', $kode(false));
        $this->assertContains('kw_kasar', $kode(false, 'tenaga_kasar'));
        $this->assertContains('sptjm', Checklist::berlaku($this->jenis('atk'), false, 'LS')->pluck('kode')->all());
    }

    public function test_master_penerima_hanya_admin_dan_koordinator_yang_mengubah(): void
    {
        $isi = ['nama' => 'CV Rekaan', 'jenis' => 'penyedia', 'bank' => 'Bank Uji', 'no_rekening' => '000111'];
        $pelaksana = User::factory()->create();

        $this->actingAs($pelaksana)->postJson('/api/penerima', $isi)->assertStatus(403);
        $id = $this->actingAs(User::factory()->denganFungsi('admin')->create())->postJson('/api/penerima', $isi)->assertCreated()->json('id');
        $this->putJson("/api/penerima/$id", ['nama' => 'CV Rekaan Baru'] + $isi)->assertOk();
        $this->actingAs($pelaksana)->getJson('/api/penerima')->assertOk()->assertJsonPath('0.nama', 'CV Rekaan Baru');
        $this->deleteJson("/api/penerima/$id")->assertStatus(403);
    }

    public function test_checklist_dikelola_admin_dan_koordinator(): void
    {
        $this->seed(JenisBelanjaSeeder::class);
        $isi = ['grup' => 'lain', 'kode' => 'tambahan', 'nama' => 'Dokumen tambahan', 'syarat' => ''];
        $this->actingAs(User::factory()->create())->postJson('/api/checklist', $isi)->assertStatus(403);
        $this->actingAs(User::factory()->denganFungsi('koordinator')->create());
        $id = $this->postJson('/api/checklist', $isi)->assertCreated()->json('id');
        $this->postJson('/api/checklist', $isi)->assertStatus(422);
        $this->deleteJson("/api/checklist/$id")->assertOk();
    }
}