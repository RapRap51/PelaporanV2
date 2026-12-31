<?php

namespace Tests\Unit;

use App\Layanan\Perjadin\Hitung;
use PHPUnit\Framework\TestCase;

class HitungPerjadinTest extends TestCase
{
    private array $tarif;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tarif = json_decode(file_get_contents(__DIR__.'/../../database/data/tarif-perjadin.json'), true);
    }

    private function p(array $ubah = []): array
    {
        return $ubah + [
            'asal' => 'Surabaya', 'tujuan' => 'Malang', 'jarak_km' => 89, 'lebih_8_jam' => false,
            'tgl_berangkat' => '2027-03-10', 'tgl_kembali' => '2027-03-12',
            'kendaraan' => 'dinas', 'bbm_harga' => 15950, 'tol' => 149000,
        ];
    }

    private function orang(string $tingkat = 'C', array $ubah = []): array
    {
        return $ubah + ['tingkat' => $tingkat, 'menginap' => true, 'hotel_harga' => 500000, 'transport' => 0, 'nyata' => []];
    }

    private function hitung(array $p, array ...$orang): array
    {
        return Hitung::hitung($p, $orang, $this->tarif);
    }

    private function rinci(array $hasil, int $i = 0): array
    {
        return array_intersect_key($hasil['peserta'][$i], array_flip(['harian', 'bbm', 'tol', 'transport', 'inap', 'total']));
    }

    public function test_dua_peserta_luar_kota(): void
    {
        $h = $this->hitung($this->p(), $this->orang(), $this->orang('D', ['menginap' => false]));

        $this->assertSame(['luar', 3, 178], [$h['jenis'], $h['hari'], $h['km_pp']]);
        $this->assertSame([2, 2], array_column($h['peserta'], 'malam'));
        $this->assertSame(['harian' => 1230000, 'bbm' => 354888, 'tol' => 149000, 'transport' => 0, 'inap' => 1000000, 'total' => 2733888], $this->rinci($h));
        $this->assertSame(['harian' => 1230000, 'bbm' => 0, 'tol' => 0, 'transport' => 0, 'inap' => 390000, 'total' => 1620000], $this->rinci($h, 1));
        $this->assertSame(4353888, $h['total']);
    }

    public function test_hotel_dibatasi_standar_tingkat(): void
    {
        $h = $this->hitung($this->p(), $this->orang('C', ['hotel_harga' => 900000]));

        $this->assertSame(1700000, $h['peserta'][0]['inap']);
    }

    public function test_dalam_kota(): void
    {
        $sehari = ['tujuan' => 'Surabaya', 'jarak_km' => 0, 'tol' => 0, 'tgl_kembali' => '2027-03-10'];

        $lama = $this->hitung($this->p($sehari + ['lebih_8_jam' => true]), $this->orang('C', ['menginap' => false]));
        $this->assertSame(['dalam8', 160000, 0, 160000], [$lama['jenis'], $lama['peserta'][0]['harian'], $lama['peserta'][0]['inap'], $lama['total']]);

        $inap = $this->hitung($this->p($sehari + ['lebih_8_jam' => true]), $this->orang());
        $this->assertSame([1, 500000], [$inap['peserta'][0]['malam'], $inap['peserta'][0]['inap']]);

        $sebentar = $this->hitung($this->p($sehari), $this->orang());
        $this->assertSame(['dalamLe8', 0], [$sebentar['jenis'], $sebentar['total']]);
    }

    public function test_angka_struk_menggantikan_perkiraan(): void
    {
        $nyata = ['bbm' => ['nominal' => 300000], 'tol' => ['nominal' => 0], 'inap' => ['nominal' => 2500000]];
        $h = $this->hitung($this->p(), $this->orang('C', ['nyata' => $nyata]));

        $this->assertSame([300000, 0, 1700000], [$h['peserta'][0]['bbm'], $h['peserta'][0]['tol'], $h['peserta'][0]['inap']]);
        // Peserta kedua tidak mendapat BBM, kecuali ia sendiri punya struknya.
        $h = $this->hitung($this->p(), $this->orang(), $this->orang('C', ['nyata' => ['bbm' => ['nominal' => 100000]]]));
        $this->assertSame(100000, $h['peserta'][1]['bbm']);
    }

    public function test_angkutan_umum(): void
    {
        $h = $this->hitung($this->p(['kendaraan' => 'umum']), $this->orang('C', ['transport' => 200000]));

        $this->assertSame([0, 0, 200000], [$h['peserta'][0]['bbm'], $h['peserta'][0]['tol'], $h['peserta'][0]['transport']]);
    }

    public function test_jarak_dan_tol_dari_tabel(): void
    {
        $this->assertSame(89, Hitung::jarak('Malang', 'Surabaya', $this->tarif));
        $this->assertSame(0, Hitung::jarak('Malang', 'Malang', $this->tarif));
        $this->assertNull(Hitung::jarak('Surabaya', 'Kota Rekaan', $this->tarif));
        $this->assertSame(149000, Hitung::tol('Malang', 'Surabaya', $this->tarif));
        // Ke Kediri lewat tol sampai keluar Jombang, lalu jalan biasa.
        $this->assertSame(155000, Hitung::tol('Kediri', 'Surabaya', $this->tarif));
        // Kota di luar ruas tol memakai tarif sampai pintu keluar terdekat.
        foreach (['Tulungagung' => 155000, 'Trenggalek' => 155000, 'Magetan' => 355000, 'Ponorogo' => 355000, 'Pacitan' => 355000,
            'Lumajang' => 228000, 'Jember' => 228000, 'Bondowoso' => 228000, 'Situbondo' => 228000, 'Banyuwangi' => 228000,
            'Lamongan' => 43000, 'Tuban' => 43000] as $kota => $pp) {
            $this->assertSame($pp, Hitung::tol('Surabaya', $kota, $this->tarif), $kota);
        }
        // Jalurnya belum pasti, jadi sengaja dibiarkan kosong.
        $this->assertSame(0, Hitung::tol('Surabaya', 'Blitar', $this->tarif));
    }
}
