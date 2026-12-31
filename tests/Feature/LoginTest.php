<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function akun(array $ubah = []): User
    {
        return User::factory()->create($ubah + ['username' => 'verifikator.satu', 'password' => 'rahasia-panjang']);
    }

    private function masuk(string $sandi = 'rahasia-panjang')
    {
        return $this->postJson('/api/masuk', ['username' => 'verifikator.satu', 'password' => $sandi]);
    }

    public function test_login_benar_dan_salah(): void
    {
        $this->akun();
        $this->masuk('salah')->assertStatus(401);
        $this->masuk()->assertOk()->assertJsonPath('username', 'verifikator.satu')->assertJsonMissingPath('password');
        $this->getJson('/api/saya')->assertOk();
        $this->postJson('/api/keluar')->assertOk();
        $this->getJson('/api/saya')->assertStatus(401);
    }

    public function test_delapan_kali_salah_dikunci(): void
    {
        $this->akun();
        for ($i = 0; $i < 8; $i++) {
            $this->masuk('salah')->assertStatus(401);
        }
        $this->masuk('salah')->assertStatus(429);
        $this->masuk()->assertStatus(429);
    }

    public function test_akun_nonaktif_ditolak(): void
    {
        $this->akun(['aktif' => false]);
        $this->masuk()->assertStatus(401);
    }

    public function test_akun_tanpa_sandi_ditolak(): void
    {
        $this->akun(['password' => null]);
        $this->masuk('')->assertStatus(422);
        $this->masuk('apa-saja-panjang')->assertStatus(401);
    }

    public function test_akun_dinonaktifkan_saat_masih_login_dikeluarkan(): void
    {
        $u = $this->akun();
        $this->masuk()->assertOk();
        $u->forceFill(['aktif' => false])->save();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/saya')->assertStatus(401);
    }

    public function test_sandi_sementara_wajib_diganti(): void
    {
        $this->akun(['harus_ganti' => true]);
        $this->masuk()->assertOk()->assertJsonPath('harus_ganti', true);
        $this->getJson('/api/saya')->assertStatus(423);
        $this->postJson('/api/sandi', ['lama' => 'rahasia-panjang', 'baru' => 'pendek123'])->assertStatus(422);
        $this->postJson('/api/sandi', ['lama' => 'salah-sekali', 'baru' => 'sandi-baru-panjang'])->assertStatus(422);
        $this->postJson('/api/sandi', ['lama' => 'rahasia-panjang', 'baru' => 'sandi-baru-panjang'])->assertOk();
        $this->getJson('/api/saya')->assertOk();
    }
}
