<?php

namespace App\Layanan;

use App\Models\Penerima;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Template dan impor penerima, mengikuti sheet "DATA ORANG" dan "DATA MAMIN" pada berkas BKU. */
class ImporPenerima
{
    private const MAKS_BARIS = 5000;

    /** judul kolom => kolom tabel (null = ada di template tetapi bukan data penerima). */
    private const SHEET = [
        'orang' => ['DATA ORANG', [
            'No.' => null, 'Bulan' => null, 'No BKU' => null, 'Nama' => 'nama', 'NIK' => 'nik', 'NIP' => 'nip', 'Jabatan' => 'jabatan',
            'Instansi' => 'instansi', 'Pangkat/Gol.' => 'pangkat', 'NPWP' => 'npwp', 'Nomor Telp' => 'telp',
            'Nama Pemilik Rekening' => 'nama_rekening', 'Nama Bank' => 'bank', 'Nomor Rekening' => 'no_rekening', 'Nama Cabang' => 'cabang',
        ]],
        'perusahaan' => ['DATA MAMIN', [
            'No.' => null, 'Bulan' => null, 'No BKU' => null, 'Nama' => 'nama_kontak', 'NIK' => 'nik', 'Nama Usaha' => 'nama', 'NPWP' => 'npwp',
            'Nomor Telp' => 'telp', 'Nama Pemilik Rekening' => 'nama_rekening', 'Nama Bank' => 'bank', 'Nomor Rekening' => 'no_rekening', 'Nama Cabang' => 'cabang',
        ]],
    ];

    private const PANJANG = [
        'nama' => 160, 'nama_kontak' => 160, 'nik' => 30, 'nip' => 30, 'jabatan' => 160, 'instansi' => 160, 'pangkat' => 60,
        'npwp' => 30, 'telp' => 30, 'nama_rekening' => 160, 'bank' => 60, 'no_rekening' => 40, 'cabang' => 80,
    ];

    public function buat(string $kategori): Spreadsheet
    {
        [$nama, $kolom] = self::SHEET[$kategori];
        $wb = new Spreadsheet;
        $ws = $wb->getActiveSheet()->setTitle($nama);
        $ws->setCellValue('A1', $kategori === 'orang' ? 'DATA DIRI PERORANGAN' : 'DATA DIRI PENYEDIA');
        $ws->fromArray(array_keys($kolom), null, 'A2');
        $akhir = Coordinate::stringFromColumnIndex(count($kolom));
        $ws->getStyle("A1:{$akhir}2")->getFont()->setBold(true);
        // Format teks agar NIK dan nomor rekening tidak diubah Excel menjadi angka.
        $ws->getStyle("A:{$akhir}")->getNumberFormat()->setFormatCode('@');
        foreach (range(1, count($kolom)) as $k) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($k))->setWidth(20);
        }

        return $wb;
    }

    /**
     * Membaca berkas; bila $simpan dan tidak ada satu pun baris salah, penerima dibuat atau diperbarui.
     * Baris dengan orang yang sama (mis. bulan berbeda) disatukan.
     *
     * @return list<array{baris:int,status:string,nama:string,keterangan:string,pesan:string}>
     */
    public function proses(string $path, string $kategori, bool $simpan): array
    {
        $orang = [];
        $salah = [];
        foreach ($this->baca($path, $kategori) as [$baris, $isi]) {
            $pesan = $this->periksa($isi);
            if ($pesan !== '') {
                $salah[] = ['baris' => $baris, 'status' => 'salah', 'nama' => $isi['nama'] ?? '(tanpa nama)', 'keterangan' => '', 'pesan' => $pesan];

                continue;
            }
            $kunci = isset($isi['nik']) ? 'nik:'.$isi['nik'] : 'nama:'.mb_strtolower($isi['nama']).'|'.($isi['no_rekening'] ?? '');
            $orang[$kunci] = ['baris' => $baris, 'isi' => $isi + ($orang[$kunci]['isi'] ?? [])];
        }

        return DB::transaction(function () use ($orang, $salah, $kategori, $simpan) {
            $jenis = $kategori === 'orang' ? ['perorangan', 'pegawai'] : ['penyedia'];
            $ada = Penerima::whereIn('jenis', $jenis)->lockForUpdate()->get();
            $hasil = [];
            $model = [];
            foreach ($orang as ['baris' => $baris, 'isi' => $isi]) {
                $p = $this->cari($ada, $isi);
                $status = 'baru';
                if ($p) {
                    $status = $p->fill($isi)->isDirty() ? 'berubah' : 'tetap';
                } else {
                    $p = new Penerima($isi + ['jenis' => $kategori === 'perusahaan' ? 'penyedia' : (isset($isi['nip']) ? 'pegawai' : 'perorangan')]);
                    $ada->push($p);
                }
                if ($status !== 'tetap') {
                    $model[] = $p;
                }
                $hasil[] = [
                    'baris' => $baris, 'status' => $status, 'nama' => $p->nama,
                    'keterangan' => trim(($p->bank ?? '').' '.($p->no_rekening ?? '')), 'pesan' => '',
                ];
            }
            if ($simpan && $salah === []) {
                foreach ($model as $p) {
                    $p->save();
                }
            }

            return [...$hasil, ...$salah];
        });
    }

    /** NIK, lalu NIP, lalu nama yang tidak bertentangan dengan NIK atau rekening yang sudah tercatat. */
    private function cari($ada, array $isi): ?Penerima
    {
        foreach (['nik', 'nip'] as $k) {
            if (isset($isi[$k]) && $p = $ada->firstWhere($k, $isi[$k])) {
                return $p;
            }
        }
        $beda = fn (Penerima $p, string $k) => isset($isi[$k]) && filled($p->$k) && $p->$k !== $isi[$k];

        return $ada->first(fn (Penerima $p) => mb_strtolower($p->nama) === mb_strtolower($isi['nama'])
            && ! $beda($p, 'nik') && ! $beda($p, 'nip') && (! $beda($p, 'no_rekening') || filled($p->nik)));
    }

    private function periksa(array $isi): string
    {
        if (! isset($isi['nama'])) {
            return 'Nama kosong.';
        }
        foreach ($isi as $k => $v) {
            if (str_starts_with($v, "\0angka")) {
                return 'NIK, NIP, atau nomor rekening tersimpan sebagai angka di Excel sehingga digitnya terpotong. Ubah format selnya menjadi Teks lalu isi ulang.';
            }
            if (mb_strlen($v) > self::PANJANG[$k]) {
                return "Isian $k terlalu panjang.";
            }
        }

        return '';
    }

    /** @return iterable<array{int, array<string,string>}> nomor baris dan isian yang tidak kosong. */
    private function baca(string $path, string $kategori): iterable
    {
        [$sheet, $kolom] = self::SHEET[$kategori];
        try {
            $pembaca = IOFactory::createReader('Xlsx');
            $nama = $pembaca->listWorksheetNames($path);
            $pilih = collect($nama)->first(fn ($n) => strcasecmp(trim($n), $sheet) === 0) ?? (count($nama) === 1 ? $nama[0] : null);
            $ws = $pilih === null ? null : $pembaca->setLoadSheetsOnly([$pilih])->load($path)->getSheet(0);
        } catch (\Throwable) {
            abort(422, 'Berkas tidak bisa dibaca. Unggah berkas .xlsx.');
        }
        abort_if($ws === null, 422, "Berkas ini tidak punya sheet \"$sheet\".");

        [$awal, $posisi] = $this->judul($ws, $kolom);
        $akhir = $ws->getHighestDataRow();
        abort_if($akhir > self::MAKS_BARIS, 422, 'Berkas terlalu besar.');

        for ($b = $awal + 1; $b <= $akhir; $b++) {
            $isi = [];
            foreach ($posisi as $k => $huruf) {
                $v = $this->nilai($ws, "$huruf$b", $k);
                if ($v !== '' && $v !== '-') {
                    $isi[$k] = $v;
                }
            }
            if ($isi !== []) {
                yield [$b, $isi];
            }
        }
    }

    /** @return array{int, array<string,string>} baris judul dan huruf kolom tiap isian. */
    private function judul(Worksheet $ws, array $kolom): array
    {
        $bakukan = fn ($t) => preg_replace('/[^a-z]/', '', mb_strtolower((string) $t));
        $dicari = [];
        foreach ($kolom as $judul => $k) {
            if ($k !== null) {
                $dicari[$bakukan($judul)] = $k;
            }
        }
        $lebar = min(Coordinate::columnIndexFromString($ws->getHighestDataColumn()), 40);
        for ($b = 1; $b <= 10; $b++) {
            $posisi = [];
            for ($i = 1; $i <= $lebar; $i++) {
                $huruf = Coordinate::stringFromColumnIndex($i);
                $k = $dicari[$bakukan($ws->getCell("$huruf$b")->getValue())] ?? null;
                if ($k !== null) {
                    $posisi[$k] ??= $huruf;
                }
            }
            if (isset($posisi['nama'], $posisi['nik'])) {
                return [$b, $posisi];
            }
        }
        abort(422, 'Judul kolom tidak dikenali. Pakai template yang diunduh dari halaman Penerima.');
    }

    private function nilai(Worksheet $ws, string $alamat, string $kolom): string
    {
        $sel = $ws->getCell($alamat);
        $v = $sel->getDataType() === DataType::TYPE_FORMULA ? $sel->getOldCalculatedValue() : $sel->getValue();
        if (is_int($v) || is_float($v)) {
            // Lebih dari 15 digit sudah tidak utuh di Excel.
            return abs($v) >= 1e15 && in_array($kolom, ['nik', 'nip', 'no_rekening'], true) ? "\0angka" : number_format((float) $v, 0, '', '');
        }

        return trim((string) $v);
    }
}
