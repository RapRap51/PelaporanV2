<?php

namespace Tests\Feature;

use App\Models\Tim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PegawaiTest extends TestCase
{
    use RefreshDatabase;

    private function impor(array $opsi = []): void
    {
        $this->artisan('sikeu:impor-pegawai', ['xlsx' => base_path('tests/fixtures/pegawai.xlsx')] + $opsi)->assertSuccessful();
    }

    private function fungsi(string $username): array
    {
        return User::firstWhere('username', $username)->fungsi();
    }

    public function test_impor_memberi_fungsi_sesuai_tanggung_jawab(): void
    {
        $this->impor();
        $this->assertSame(['ketua_tim', 'pelaksana'], $this->fungsi('ketua.satu'));
        $this->assertSame(['koordinator', 'pelaksana'], $this->fungsi('koor.satu'));
        $this->assertSame(['keuangan', 'pelaksana'], $this->fungsi('uang.satu'));
        $this->assertNull(User::firstWhere('username', 'koor.satu')->tim_id);
        $this->assertNull(User::firstWhere('username', 'uang.satu')->password);
    }

    public function test_impor_ulang_tidak_menggandakan(): void
    {
        $this->impor();
        $n = User::count();
        $this->impor();
        $this->assertSame(4, $n);
        $this->assertSame($n, User::count());
    }

    public function test_tim_kebijakan_dipetakan_ke_sub_0003(): void
    {
        $this->impor();
        $this->assertSame('4.01.08.1.02.0003', User::firstWhere('username', 'uang.satu')->tim->kode_sub);
    }

    public function test_ppkom_dan_admin_diberikan_lewat_opsi(): void
    {
        $this->impor(['--ppkom' => 'ketua.satu', '--admin' => 'uang.satu']);
        $this->assertContains('ppkom', $this->fungsi('ketua.satu'));
        $this->assertContains('admin', $this->fungsi('uang.satu'));
    }

    public function test_hanya_admin_mengubah_fungsi_akun(): void
    {
        $target = User::factory()->create();
        $koor = User::factory()->denganFungsi('koordinator')->create();
        $admin = User::factory()->denganFungsi('admin')->create();
        $isi = ['fungsi' => ['keuangan'], 'tim_id' => Tim::first()->id, 'aktif' => true];

        $this->actingAs($koor)->putJson("/api/pengguna/{$target->id}", $isi)->assertStatus(403);
        $this->actingAs($admin)->putJson("/api/pengguna/{$target->id}", $isi)->assertOk();
        $this->assertSame(['keuangan', 'pelaksana'], $target->refresh()->fungsi());
    }

    public function test_admin_membuat_akun_dan_sandi_sementara(): void
    {
        $admin = User::factory()->denganFungsi('admin')->create();
        $id = $this->actingAs($admin)->postJson('/api/pengguna', ['username' => 'baru.sekali', 'nama' => 'Baru Sekali', 'fungsi' => []])
            ->assertCreated()->json('id');
        $sandi = $this->postJson("/api/pengguna/$id/sandi-sementara")->assertOk()->json('sandi');

        $this->assertGreaterThanOrEqual(10, strlen($sandi));
        $this->assertTrue(User::find($id)->harus_ganti);
        $this->actingAs(User::factory()->create())->postJson("/api/pengguna/$id/sandi-sementara")->assertStatus(403);
    }
}
