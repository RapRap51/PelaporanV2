<?php

namespace App\Layanan;

use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Menyimpan BKU lama sebagai arsip baca saja, terpisah dari SPJ.
 * Hanya lembar "BKU TAMPIL ..." yang dibaca; lembar data pribadi tidak pernah dimuat.
 */
class ImporBku
{
    private const KOLOM_TANGGAL = ['TANGGAL LUNAS BAYAR', 'TGL. SPT', 'TGL. BERANGKAT', 'TGL. KEMBALI', 'TANGGAL PENAGIHAN'];

    private const BULAN = ['jan' => 1, 'feb' => 2, 'peb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'ags' => 8, 'sep' => 9, 'okt' => 10, 'nov' => 11, 'nop' => 11, 'des' => 12];

    private const BARIS_MAKS = 5000;

    private const KOLOM_UANG = ['PENERIMAAN', 'PENGELUARAN TUNAI', 'PENGELUARAN TRANSFER'];

    /** @return array{tahun:int, jumlah:int} */
    public function impor(string $path): array
    {
        Sumberdaya::lega();

        try {
            $pembaca = new Xlsx;
            $lembar = array_values(array_filter(
                $pembaca->listWorksheetNames($path),
                fn ($n) => preg_match('/^BKU TAMPIL\s+\d{4}$/i', trim($n)),
            ));
            $nama = $lembar[0] ?? null;
            if ($nama !== null) {
                $pembaca->setReadDataOnly(true);
                $pembaca->setLoadSheetsOnly([$nama]);
                $ws = $pembaca->load($path)->getSheet(0);
            }
        } catch (Throwable) {
            abort(422, 'Berkas tidak dapat dibaca. Pastikan formatnya .xlsx.');
        }
        abort_if($nama === null, 422, 'Tidak ada lembar "BKU TAMPIL <tahun>".');

        $tahun = (int) substr(trim($nama), -4);
        $baris = $this->urai($ws);
        abort_if($baris === [], 422, 'Lembar BKU tidak berisi data. Pastikan ada kolom KODE REKENING dan URAIAN.');

        DB::transaction(function () use ($tahun, $baris) {
            DB::table('bku_arsip')->where('tahun', $tahun)->delete();
            foreach (array_chunk($baris, 500, true) as $potong) {
                DB::table('bku_arsip')->insert(array_map(
                    fn ($n, $data) => ['tahun' => $tahun, 'baris' => $n, 'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)],
                    array_keys($potong), $potong,
                ));
            }
        });

        return ['tahun' => $tahun, 'jumlah' => count($baris)];
    }

    /** @return array<int, array<string, mixed>> nomor baris Excel => isi per judul kolom */
    private function urai(Worksheet $ws): array
    {
        $judul = [];
        $mulai = 0;
        for ($r = 1; $r <= 6 && ! $mulai; $r++) {
            if (preg_match('/KODE REKENING/i', (string) $ws->getCell("H$r")->getValue())
                && preg_match('/URAIAN/i', (string) $ws->getCell("K$r")->getValue())) {
                $mulai = $r + 1;
                foreach ($ws->getRowIterator($r, $r)->current()->getCellIterator('A', 'BB') as $sel) {
                    $teks = trim(preg_replace('/\s+/', ' ', (string) $sel->getValue()));
                    if ($teks !== '') {
                        $judul[$sel->getColumn()] = $teks;
                    }
                }
            }
        }
        if (! $mulai) {
            return [];
        }

        $hasil = [];
        $akhir = min($ws->getHighestDataRow(), self::BARIS_MAKS);
        for ($r = $mulai; $r <= $akhir; $r++) {
            $data = [];
            foreach ($judul as $kolom => $nama) {
                if (! $ws->cellExists("$kolom$r")) {
                    continue;
                }
                $sel = $ws->getCell("$kolom$r");
                $v = $sel->isFormula() ? $sel->getOldCalculatedValue() : $sel->getValue();
                $v = $this->rapikan($nama, is_object($v) ? (string) $v : $v);
                if ($v !== null && $v !== '') {
                    $data[$nama] = $v;
                }
            }
            $kunci = array_change_key_case($data, CASE_UPPER);
            if ($this->barisData($ws, $r, $judul, $kunci)) {
                $hasil[$r] = $data;
            }
        }

        return $hasil;
    }

    /**
     * Baris disimpan bila punya uraian, kode, atau nilai uang. Baris jumlah dan baris kosong berumus dilewati.
     *
     * @param  array<string, string>  $judul  huruf kolom => judul
     * @param  array<string, mixed>  $data  judul (huruf besar) => isi
     */
    private function barisData(Worksheet $ws, int $r, array $judul, array $data): bool
    {
        if (isset($data['KODE REKENING'])) {
            return true;
        }
        if (isset($data['URAIAN'])) {
            return ! in_array(strtoupper((string) $data['URAIAN']), ['JUMLAH', 'TOTAL'], true);
        }

        $adaNilai = false;
        foreach ($judul as $kolom => $nama) {
            if (! in_array(strtoupper($nama), self::KOLOM_UANG, true) || ! $ws->cellExists("$kolom$r")) {
                continue;
            }
            if (preg_match('/^=\s*(SUM|SUBTOTAL)\(/i', (string) $ws->getCell("$kolom$r")->getValue())) {
                return false;
            }
            $nilai = $data[strtoupper($nama)] ?? null;
            $adaNilai = $adaNilai || (is_numeric($nilai) && $nilai != 0);
        }

        return $adaNilai;
    }

    private function rapikan(string $judul, mixed $v): mixed
    {
        if (is_string($v)) {
            $v = trim(preg_replace('/\s+/u', ' ', $v) ?? $v);
        }
        $judul = strtoupper($judul);

        if (in_array($judul, self::KOLOM_TANGGAL, true)) {
            return $this->tanggal($v);
        }
        if ($judul === 'KODE REKENING') {
            $angka = preg_replace('/[\s.\'’`]+/u', '', (string) $v);

            return preg_match('/^\d{12}$/', $angka) ? $angka : $v;
        }
        if (is_float($v) && floor($v) == $v && abs($v) < 1e15) {
            return (int) $v;
        }

        return $v;
    }

    /** Tanggal Excel, "18 Maret 2025", atau sudah berbentuk TTTT-BB-HH. Teks lain dibiarkan apa adanya. */
    private function tanggal(mixed $v): mixed
    {
        if ((is_int($v) || is_float($v)) && $v > 30000 && $v < 70000) {
            return Date::excelToDateTimeObject($v)->format('Y-m-d');
        }
        if (is_string($v) && preg_match('/^(\d{1,2})\s*([A-Za-z]+)\s*(\d{4})$/', $v, $m)) {
            $bulan = self::BULAN[strtolower(substr($m[2], 0, 3))] ?? null;
            if ($bulan && checkdate($bulan, (int) $m[1], (int) $m[3])) {
                return sprintf('%04d-%02d-%02d', $m[3], $bulan, $m[1]);
            }
        }

        return $v;
    }
}