<?php

namespace Tests\Support;

use App\Layanan\AlurSpj;
use App\Layanan\DaftarKegiatan;
use App\Models\Berkas;
use App\Models\Checklist;
use App\Models\JenisBelanja;
use App\Models\Penerima;
use App\Models\Perjadin;
use App\Layanan\Perjadin\SimpanPerjadin;
use App\Models\Spj;
use Database\Seeders\JenisBelanjaSeeder;
use Illuminate\Support\Facades\DB;
use App\Models\Kegiatan;
use App\Models\Rekening;
use App\Models\Tim;
use App\Models\User;

/** Data uji bersama. Waktu dibekukan oleh tes pada Rabu 2027-03-10. */
class Skenario
{
    private array $akun = [];

    private int $urut = 0;

    private ?Rekening $rekeningBawaan = null;

    private const PERAN = [
        // peran => [fungsi, nomor tim]
        'pelaksana' => [null, 1],
        'pelaksana_lain' => [null, 3],
        'ketua' => ['ketua_tim', 1],
        'ketua_lain' => ['ketua_tim', 3],
        'keuangan' => ['keuangan', 2],
        'keuangan_lain' => ['keuangan', 2],
        'koordinator' => ['koordinator', null],
        'admin' => ['admin', null],
    ];

    public function tim(int $nomor): int
    {
        return Tim::where('kode_sub', "4.01.08.1.02.000$nomor")->value('id');
    }

    public function user(string $peran): User
    {
        [$fungsi, $tim] = self::PERAN[$peran];

        return $this->akun[$peran] ??= User::factory()
            ->denganFungsi(...($fungsi ? [$fungsi] : []), ...['pelaksana'])
            ->create(['username' => str_replace('_', '.', $peran), 'tim_id' => $tim ? $this->tim($tim) : null]);
    }

    public function rekening(int $pagu, int $tim = 1, int $tahun = 2027): Rekening
    {
        $kode = '51020101'.str_pad((string) ++$this->urut, 4, '0', STR_PAD_LEFT);

        return Rekening::create([
            'tim_id' => $this->tim($tim), 'tahun' => $tahun, 'kode' => $kode, 'kode_rka' => Rekening::kodeRka($kode),
            'nama' => "Rekening uji {$this->urut}", 'pagu_murni' => $pagu, 'pagu' => $pagu,
        ]);
    }

    public function dataKegiatan(array $ubah = []): array
    {
        if (! isset($ubah['estimasi'])) {
            $this->rekeningBawaan ??= $this->rekening(100_000_000);
            $ubah['estimasi'] = [[$this->rekeningBawaan->id, 1_000_000]];
        }

        return $ubah + [
            'jenis' => 'rapat', 'judul' => 'Rapat uji', 'tgl_mulai' => '2027-03-12', 'tgl_selesai' => $ubah['tgl_mulai'] ?? '2027-03-12',
        ];
    }

    private ?Penerima $penerima = null;

    /** Menanam jenis belanja dan checklist; akun keuangan menjadi verifikator semua jenis. */
    public function siapkan(): static
    {
        (new JenisBelanjaSeeder)->run();
        JenisBelanja::query()->update(['verifikator_id' => $this->user('keuangan')->id]);

        return $this;
    }

    public function jenis(string $kode = 'mamin'): JenisBelanja
    {
        return JenisBelanja::firstWhere('kode', $kode);
    }

    public function penerima(): Penerima
    {
        return $this->penerima ??= Penerima::create(['nama' => 'CV Rekaan', 'jenis' => 'penyedia']);
    }

    public function dataSpj(array $ubah = []): array
    {
        if (! isset($ubah['kegiatan_id'])) {
            $kegiatan = $this->kegiatan(isset($ubah['rekening_id']) ? ['estimasi' => [[$ubah['rekening_id'], 1]]] : []);
            $ubah['kegiatan_id'] = $kegiatan->id;
        }
        $ubah['rekening_id'] ??= Kegiatan::find($ubah['kegiatan_id'])->estimasi()->value('rekening_id');

        return $ubah + [
            'jenis_belanja_id' => $this->jenis()->id, 'penerima_id' => $this->penerima()->id,
            'uraian' => 'Konsumsi rapat uji', 'nominal' => 500_000, 'bayar' => 'TRANSFER', 'metode' => 'GU',
            'epurch' => false, 'tgl_lunas' => '2027-03-12',
        ];
    }

    /** SPJ langsung di basis data; 'status' dan 'pemilik_id' boleh diisi untuk keperluan uji. */
    public function spj(array $ubah = []): Spj
    {
        $data = $this->dataSpj($ubah) + ['status' => 'draf', 'pemilik_id' => $this->user('pelaksana')->id];
        $spj = (new Spj)->forceFill($data);
        $spj->save();

        return $spj->refresh();
    }

    public function berkas(?int $userId = null): Berkas
    {
        return Berkas::create([
            'user_id' => $userId ?? $this->user('pelaksana')->id, 'nama' => 'uji.pdf',
            'mime' => 'application/pdf', 'ukuran' => 1, 'path' => 'uji.pdf',
        ]);
    }

    /** Mengunggah semua dokumen yang berlaku; mengembalikan id checklist-nya. */
    public function lengkapi(Spj $spj): array
    {
        $ids = [];
        foreach (Checklist::untuk($spj) as $c) {
            DB::table('spj_dokumen')->updateOrInsert(
                ['spj_id' => $spj->id, 'checklist_id' => $c->id], ['berkas_id' => $this->berkas($spj->pemilik_id)->id],
            );
            $ids[] = $c->id;
        }

        return $ids;
    }

    /** Menjalankan alur sungguhan: ajukan, verifikasi, validasi. */
    public function draftBku(array $ubah = []): Spj
    {
        $spj = $this->spj($ubah);
        $fisik = $this->lengkapi($spj);
        $alur = app(AlurSpj::class);
        $alur->jalankan($spj, 'ajukan', $this->user('pelaksana'));
        $alur->jalankan($spj, 'verifikasi', $this->user('keuangan'), ['fisik' => $fisik]);

        return $alur->jalankan($spj, 'validasi', $this->user('ketua'));
    }

    /** Surabaya-Malang 3 hari: peserta tingkat C menginap dan tingkat D tidak; total 4.353.888. */
    public function dataPerjadin(array $ubah = []): array
    {
        $this->user('pelaksana')->update(['tingkat' => 'C', 'nip' => '199001012010011001', 'jabatan' => 'Analis']);
        $this->user('pelaksana_lain')->update(['tingkat' => 'D', 'nip' => '199002022010011002']);
        if (! isset($ubah['kegiatan_id'])) {
            $rekening = $this->rekening(100_000_000);
            $ubah['kegiatan_id'] = $this->kegiatan(['jenis' => 'perjadin', 'tgl_selesai' => '2027-03-14', 'estimasi' => [[$rekening->id, 5_000_000]]])->id;
            $ubah['rekening_id'] ??= $rekening->id;
        }
        $ubah['rekening_id'] ??= Kegiatan::find($ubah['kegiatan_id'])->estimasi()->value('rekening_id');

        return $ubah + [
            'asal' => 'Surabaya', 'tujuan' => 'Malang', 'lebih_8_jam' => false,
            'tgl_berangkat' => '2027-03-12', 'tgl_kembali' => '2027-03-14',
            'maksud' => 'Monitoring rekaan', 'dasar' => 'Nota dinas rekaan', 'no_spt' => '094/1/2027', 'tgl_spt' => '2027-03-10',
            'kendaraan' => 'dinas', 'bbm_jenis' => 'Pertamax (RON 92)',
            'peserta' => [
                ['user_id' => $this->user('pelaksana')->id, 'menginap' => true, 'hotel_harga' => 500_000],
                ['user_id' => $this->user('pelaksana_lain')->id, 'menginap' => false],
            ],
        ];
    }

    public function perjadin(array $ubah = []): Perjadin
    {
        return app(SimpanPerjadin::class)->simpan($this->user('pelaksana'), null, $this->dataPerjadin($ubah));
    }

    public function kegiatan(array $ubah = [], string $pembuat = 'pelaksana'): Kegiatan
    {
        return app(DaftarKegiatan::class)->buat($this->user($pembuat), $this->dataKegiatan($ubah));
    }
}