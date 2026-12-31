<?php

namespace Tests\Feature;

use App\Models\Rekening;
use App\Models\Spj;
use App\Models\User;
use Database\Seeders\ContohSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class ContohSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_menolak_database_selain_demo(): void
    {
        $this->expectException(RuntimeException::class);

        (new ContohSeeder)->run();
    }

    public function test_mengisi_data_contoh_setahun_yang_taat_batas(): void
    {
        // Hanya nama yang diganti agar pengaman seeder lolos; koneksinya tetap database tes.
        $asli = DB::connection()->getDatabaseName();
        DB::connection()->setDatabaseName('sikeu_demo');
        try {
            (new ContohSeeder)->run();
        } finally {
            DB::connection()->setDatabaseName($asli);
        }

        $this->assertSame(range(1, 12), Spj::all()->map(fn ($s) => $s->kegiatan->tgl_mulai->month)->unique()->sort()->values()->all());
        foreach (['draf', 'diajukan', 'terverifikasi', 'draft_bku', 'terkirim', 'selesai'] as $status) {
            $this->assertTrue(Spj::where('status', $status)->exists(), "tidak ada SPJ $status");
        }
        foreach (Rekening::where('tahun', 2026)->get() as $r) {
            $this->assertLessThanOrEqual($r->pagu, (int) Spj::where('rekening_id', $r->id)->sum('nominal'));
            $this->assertSame($r->pagu, (int) DB::table('rak')->where('rekening_id', $r->id)->sum('nilai'));
        }

        $admin = User::firstWhere('username', 'demo.admin');
        $this->actingAs($admin)->getJson('/api/spj/'.Spj::where('status', 'selesai')->value('id'))->assertOk();

        // Alur bisa diteruskan: yang menunggu verifikasi dapat diverifikasi tanpa mengunggah apa pun.
        $diajukan = Spj::where('status', 'diajukan')->firstOrFail();
        $verifikator = User::firstWhere('username', 'demo.keuangan');
        $this->actingAs($verifikator)->postJson("/api/spj/{$diajukan->id}/aksi", ['aksi' => 'verifikasi', 'fisik' => []])->assertOk();
        $this->assertTrue(password_verify(DemoSeeder::SANDI, $diajukan->pemilik->password));
    }
}
