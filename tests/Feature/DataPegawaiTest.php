<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Skenario;
use Tests\TestCase;

class DataPegawaiTest extends TestCase
{
    use RefreshDatabase;

    private Skenario $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->s = (new Skenario)->siapkan();
    }

    public function test_impor_mencocokkan_nip_tanpa_spasi(): void
    {
        $cocok = $this->s->user('pelaksana');
        $cocok->update(['nip' => '19900101 201001 1 001']);
        $lain = $this->s->user('ketua');
        $lain->update(['nip' => '199002022010011002']);
        $jumlah = User::count();

        $berkas = tempnam(sys_get_temp_dir(), 'seed');
        $pegawai = [
            ['nip' => '199001012010011001', 'nama' => 'Rekaan', 'jabatan' => 'Analis', 'pangkat' => 'Penata', 'gol' => 'III/c', 'tingkat' => 'C'],
            ['nip' => '198001012000011009', 'nama' => 'Tidak Ada', 'jabatan' => '-', 'pangkat' => '-', 'gol' => '-', 'tingkat' => 'D'],
        ];
        file_put_contents($berkas, "<?php\nreturn <<<'J'\n".json_encode(['perjadin' => ['pegawai' => $pegawai]])."\nJ;\n");

        $this->artisan('sikeu:impor-data-perjadin', ['seed' => $berkas])
            ->expectsOutputToContain('Cocok: 1, tidak cocok: 1.')->assertSuccessful();
        unlink($berkas);

        $cocok->refresh();
        $this->assertSame(['Penata', 'III/c', 'Analis', 'C'], [$cocok->pangkat, $cocok->golongan, $cocok->jabatan, $cocok->tingkat]);
        $this->assertNull($lain->refresh()->tingkat);
        $this->assertSame($jumlah, User::count());
    }

    public function test_admin_mengisi_tingkat(): void
    {
        $u = $this->s->user('pelaksana');
        $data = ['fungsi' => ['pelaksana'], 'tim_id' => $u->tim_id, 'aktif' => true];

        $this->actingAs($this->s->user('admin'))->putJson("/api/pengguna/{$u->id}", $data + ['tingkat' => 'B', 'jabatan' => 'Analis', 'pangkat' => 'Penata', 'golongan' => 'III/c'])
            ->assertOk()->assertJsonPath('tingkat', 'B');
        // Menyimpan tanpa isian pegawai tidak menghapusnya.
        $this->actingAs($this->s->user('admin'))->putJson("/api/pengguna/{$u->id}", $data)->assertJsonPath('tingkat', 'B')->assertJsonPath('jabatan', 'Analis');
    }

    public function test_tingkat_di_luar_a_d_ditolak(): void
    {
        $u = $this->s->user('pelaksana');

        $this->actingAs($this->s->user('admin'))->putJson("/api/pengguna/{$u->id}", ['fungsi' => [], 'aktif' => true, 'tingkat' => 'E'])->assertStatus(422);
    }
}
