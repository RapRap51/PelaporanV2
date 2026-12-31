<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Skenario;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
        /* Akun uji dibuat saat pertama dipanggil; buat semua sebelum daftar pegawai diambil. */
        array_map($this->s->user(...), ['pelaksana', 'pelaksana_lain', 'ketua', 'keuangan', 'koordinator']);
    }

    private function kartu(string $peran)
    {
        $data = $this->actingAs($this->s->user($peran))->getJson('/api/monitoring?tahun=2027')->assertOk()->json('pegawai');

        return collect($data)->keyBy('id');
    }

    private function tugas($kartu, string $peran): array
    {
        return collect($kartu[$this->s->user($peran)->id]['tugas'])->pluck('id')->all();
    }

    public function test_tugas_dibagikan_ke_orang_yang_harus_mengerjakan(): void
    {
        $draf = $this->s->spj()->id;
        $kembali = $this->s->spj(['status' => 'dikembalikan'])->id;
        $diajukan = $this->s->spj(['status' => 'diajukan'])->id;
        $terverifikasi = $this->s->spj(['status' => 'terverifikasi'])->id;

        $kartu = $this->kartu('koordinator');

        $this->assertSame([$draf, $kembali], $this->tugas($kartu, 'pelaksana'));
        $this->assertSame([$diajukan], $this->tugas($kartu, 'keuangan'));
        $this->assertSame([$terverifikasi], $this->tugas($kartu, 'ketua'));
        $this->assertSame([], $this->tugas($kartu, 'pelaksana_lain'));
        $this->assertSame(2, $kartu[$this->s->user('pelaksana')->id]['menunggu_lain']);
    }

    public function test_ketua_tim_hanya_melihat_anggota_timnya(): void
    {
        $kartu = $this->kartu('ketua');

        $this->assertTrue($kartu->has($this->s->user('pelaksana')->id));
        $this->assertTrue($kartu->has($this->s->user('ketua')->id));
        $this->assertFalse($kartu->has($this->s->user('pelaksana_lain')->id));
    }

    public function test_akun_admin_murni_tidak_dihitung_sebagai_pegawai(): void
    {
        $admin = $this->s->user('admin')->id;

        $kartu = $this->kartu('koordinator');

        $this->assertFalse($kartu->has($admin));
        $this->assertTrue($kartu->has($this->s->user('koordinator')->id));
        $this->assertTrue($kartu->has($this->s->user('pelaksana')->id));
    }

    public function test_pelaksana_tidak_boleh_membuka_monitoring(): void
    {
        $this->actingAs($this->s->user('pelaksana'))->getJson('/api/monitoring?tahun=2027')->assertForbidden();
    }
}
