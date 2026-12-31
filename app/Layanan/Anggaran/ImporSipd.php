<?php

namespace App\Layanan\Anggaran;

use App\Models\Rekening;
use App\Models\Tim;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Throwable;

/** Membaca rekap belanja SIPD: baris rinci dijumlahkan menjadi pagu per sub kegiatan dan rekening. */
class ImporSipd
{
    private const KOLOM = ['sub' => 'Kode Sub Kegiatan', 'kode' => 'Kode Akun', 'nama' => 'Akun', 'pagu' => 'Total Harga (Rp)'];

    private const MAKS_BARIS = 10000;

    /** Susunan kolom rekap belanja SIPD, dipakai template agar bentuknya sama. */
    private const JUDUL_SIPD = [
        'Kode Urusan', 'Urusan', 'Kode Bidang Urusan', 'Bidang Urusan', 'Kode Program', 'Program', 'Kode Kegiatan', 'Kegiatan',
        'Kode Sub Kegiatan', 'Sub Kegiatan', 'Kode Perangkat Daerah', 'Perangkat Daerah', 'Kode Unit', 'Unit', 'Kode Akun', 'Akun',
        'Paket/Kelompok Belanja', 'Keterangan Belanja', 'Sumber Dana', 'Nama Penerima Bantuan', 'Kode Standar Harga', 'Standar Harga',
        'Spesifikasi', 'Koefisien Murni', 'Harga Satuan Murni (Rp)', 'Total Harga Murni (Rp)', 'Koefisien', 'Harga Satuan (Rp)', 'Total Harga (Rp)',
    ];

    private const PETUNJUK = [
        'Cara mengisi template anggaran (susunannya sama dengan rekap belanja SIPD)',
        '1. Tarikan SIPD bisa langsung diunggah. Template ini hanya perlu bila mengisi sendiri.',
        '2. Yang dibaca: Kode Sub Kegiatan, Kode Akun, Akun, dan Total Harga (Rp). Kolom lain boleh kosong.',
        '3. Baris dengan sub kegiatan dan kode akun yang sama dijumlahkan.',
        '4. Total Harga diisi nilai SETELAH perubahan, bukan selisihnya.',
        '5. Jangan mengubah judul kolom.',
    ];

    public function __construct(private UbahPagu $ubah) {}

    /** Satu baris per rekening yang sudah ada, dalam bentuk rekap SIPD. */
    public function buat(int $tahun): Spreadsheet
    {
        $wb = new Spreadsheet;
        $ws = $wb->getActiveSheet()->setTitle("Rekap APBD $tahun");
        $ws->setCellValue('A1', 'REKAP PERBANDINGAN APBD MURNI DENGAN PERGESERAN TERAKHIR ATAU PERUBAHAN');
        $ws->setCellValue('A2', 'PEMERINTAH PROVINSI JAWA TIMUR');
        $ws->setCellValue('A3', "TAHUN ANGGARAN $tahun");
        $ws->fromArray(self::JUDUL_SIPD, null, 'A5');
        $ws->getStyle('A5:AC5')->getFont()->setBold(true);
        foreach (range(1, count(self::JUDUL_SIPD)) as $k) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($k))->setWidth(18);
        }
        $ws->getColumnDimension('P')->setWidth(70);

        $rekening = Rekening::with('tim')->where('tahun', $tahun)->get()
            ->sortBy([fn ($a, $b) => [$a->tim->kode_sub, $a->kode] <=> [$b->tim->kode_sub, $b->kode]])->values();
        foreach ($rekening as $i => $r) {
            $n = $i + 6;
            foreach (['I' => $r->tim->kode_sub, 'J' => $r->tim->nama_sub, 'O' => $r->kode_rka, 'P' => $r->nama] as $kolom => $teks) {
                $ws->setCellValueExplicit("$kolom$n", $teks, DataType::TYPE_STRING);
            }
            $ws->setCellValueExplicit("Z$n", $r->pagu_murni, DataType::TYPE_NUMERIC);
            $ws->setCellValueExplicit("AC$n", $r->pagu, DataType::TYPE_NUMERIC);
        }
        $ws->getStyle('Z6:AC'.($rekening->count() + 6))->getNumberFormat()->setFormatCode('#,##0');

        $petunjuk = $wb->createSheet()->setTitle('Petunjuk');
        $petunjuk->fromArray(array_map(fn ($t) => [$t], self::PETUNJUK));
        $petunjuk->getColumnDimension('A')->setWidth(100);
        $wb->setActiveSheetIndex(0);

        return $wb;
    }

    /**
     * Membaca dan memeriksa berkas. Bila $simpan dan tidak ada baris salah, perubahan diterapkan.
     * Status `tidak_di_berkas` hanya pemberitahuan: rekeningnya tidak diubah.
     *
     * @return array<int, array{baris:?int, status:string, kode:?string, nama:?string, pagu_lama:?int, pagu_baru:?int, pesan:?string}>
     */
    public function proses(string $path, int $tahun, string $jenis, string $dasar, ?User $u, bool $simpan): array
    {
        $isi = $this->baca($path, $tahun);
        $tim = Tim::pluck('id', 'kode_sub');
        $salah = $jumlah = [];

        foreach ($isi as $nomor => $b) {
            $sub = trim((string) $b['sub']);
            $nama = trim((string) $b['nama']);
            $kode12 = Rekening::kode12((string) $b['kode']);
            $angka = $this->rupiah($b['pagu']);

            $pesan = match (true) {
                ! isset($tim[$sub]) => 'Sub kegiatan tidak dikenal.',
                $kode12 === null => 'Kode akun tidak sah.',
                $nama === '' || mb_strlen($nama) > 255 => 'Nama akun kosong atau terlalu panjang.',
                $angka === null => 'Total Harga harus angka rupiah bulat, 0 atau lebih.',
                default => null,
            };
            if ($pesan !== null) {
                $salah[] = ['baris' => $nomor, 'status' => 'salah', 'kode' => $kode12, 'nama' => $nama, 'pagu_lama' => null, 'pagu_baru' => $angka, 'pesan' => $pesan];

                continue;
            }

            $jumlah["$sub|$kode12"] ??= ['baris' => $nomor, 'data' => ['tim_id' => $tim[$sub], 'tahun' => $tahun, 'kode' => $kode12, 'nama' => $nama, 'pagu' => 0]];
            $jumlah["$sub|$kode12"]['data']['pagu'] += $angka;
        }

        abort_if($jumlah === [] && $salah === [], 422, 'Berkas tidak berisi baris belanja.');

        $ada = Rekening::where('tahun', $tahun)->orderBy('tim_id')->orderBy('kode')->get()->keyBy(fn (Rekening $r) => "{$r->tim_id}|{$r->kode}");
        $hasil = $sah = [];
        foreach (array_values($jumlah) as $j) {
            $d = $j['data'];
            $r = $ada->pull("{$d['tim_id']}|{$d['kode']}");
            $sah[] = $d;
            $hasil[] = ['baris' => $j['baris'], 'status' => UbahPagu::status($r, $d['pagu'], $jenis), 'kode' => $d['kode'], 'nama' => $d['nama'], 'pagu_lama' => $r?->pagu, 'pagu_baru' => $d['pagu'], 'pesan' => null];
        }

        if ($salah !== []) {
            // Yang salah ditaruh di akhir agar urutan baris hasil penjumlahan tetap.
            return [...$hasil, ...$salah];
        }

        foreach ($ada->where('pagu', '>', 0) as $r) {
            $hasil[] = ['baris' => null, 'status' => 'tidak_di_berkas', 'kode' => $r->kode, 'nama' => $r->nama, 'pagu_lama' => $r->pagu, 'pagu_baru' => null, 'pesan' => 'Tidak ada di berkas, tidak diubah.'];
        }

        if ($simpan) {
            $this->ubah->terapkan($sah, $jenis, 'impor', $u, $dasar, null);
        }

        return $hasil;
    }

    /** @return array<int, array{sub:mixed, kode:mixed, nama:mixed, pagu:mixed}> berindeks nomor baris Excel */
    private function baca(string $path, int $tahun): array
    {
        try {
            $pembaca = IOFactory::createReader('Xlsx');
            $pembaca->setReadDataOnly(true);
            [$ws, $judul, $kolom, $tahunBerkas] = $this->cariJudul($pembaca->load($path));

            $baris = [];
            $akhir = $ws === null ? 0 : $ws->getHighestDataRow();
            if ($akhir <= self::MAKS_BARIS) {
                for ($n = $judul + 1; $ws !== null && $n <= $akhir; $n++) {
                    $isi = array_map(fn ($k) => $ws->getCell($k.$n)->getCalculatedValue(), $kolom);
                    // Baris tanpa kode sub maupun kode akun bukan baris belanja.
                    if (trim((string) $isi['sub']) !== '' || trim((string) $isi['kode']) !== '') {
                        $baris[$n] = $isi;
                    }
                }
            }
        } catch (Throwable) {
            abort(422, 'Berkas tidak dapat dibaca. Unggah rekap .xlsx dari SIPD.');
        }

        abort_if($ws === null, 422, 'Ini bukan rekap SIPD: tidak ada kolom '.implode(', ', self::KOLOM).'.');
        abort_if($akhir > self::MAKS_BARIS, 422, 'Berkas terlalu panjang (lebih dari '.self::MAKS_BARIS.' baris).');
        abort_if($tahunBerkas !== null && $tahunBerkas !== $tahun, 422, "Berkas ini untuk tahun anggaran $tahunBerkas, bukan $tahun.");

        return $baris;
    }

    /** Kolom dicari menurut judulnya di 20 baris pertama tiap lembar. */
    private function cariJudul(Spreadsheet $wb): array
    {
        foreach ($wb->getAllSheets() as $ws) {
            $atas = $ws->rangeToArray('A1:'.$ws->getHighestDataColumn().'20', null, false, false, true);
            $tahun = null;
            foreach ($atas as $n => $sel) {
                $teks = array_map(fn ($v) => trim((string) $v), $sel);
                if (preg_match('/TAHUN ANGGARAN\s+(\d{4})/i', implode(' ', $teks), $m)) {
                    $tahun = (int) $m[1];
                }
                $kolom = array_map(fn ($judul) => array_search($judul, $teks, true), self::KOLOM);
                if (! in_array(false, $kolom, true)) {
                    return [$ws, $n, $kolom, $tahun];
                }
            }
        }

        return [null, 0, [], null];
    }

    private function rupiah(mixed $v): ?int
    {
        if ($v === null || $v === '') {
            return 0;
        }
        if (is_string($v) && preg_match('/^\d{1,15}$/', $v)) {
            return (int) $v;
        }

        return (is_int($v) || is_float($v)) && $v >= 0 && $v <= 1e15 && floor($v) == $v ? (int) $v : null;
    }
}
