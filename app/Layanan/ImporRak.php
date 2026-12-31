<?php

namespace App\Layanan;

use App\Models\Rekening;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Throwable;

/** Templat Target Anggaran: satu baris per rekening, dua belas kolom bulan. */
class ImporRak
{
    private const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    private const JUDUL = ['Kode Sub Kegiatan', 'Sub Kegiatan', 'Kode Rekening', 'Nama Rekening', 'Pagu'];

    public function __construct(private Rak $rak) {}

    public function buat(int $tahun): Spreadsheet
    {
        $wb = new Spreadsheet;
        $ws = $wb->getActiveSheet()->setTitle("Target $tahun");
        $ws->fromArray([...self::JUDUL, ...self::BULAN, 'Jumlah', 'Selisih'], null, 'A1');
        $ws->getStyle('A1:S1')->getFont()->setBold(true);
        foreach (range('A', 'S') as $k) {
            $ws->getColumnDimension($k)->setWidth(14);
        }
        $ws->getColumnDimension('D')->setWidth(55);
        $ws->freezePane('F2');

        $rekening = $this->rekening($tahun);
        $rencana = $this->rak->rencana($rekening->pluck('id')->all());
        foreach ($rekening->values() as $i => $r) {
            $n = $i + 2;
            foreach (['A' => $r->tim->kode_sub, 'B' => $r->tim->nama_sub, 'C' => $r->kode_rka, 'D' => $r->nama] as $kolom => $teks) {
                $ws->setCellValueExplicit("$kolom$n", $teks, DataType::TYPE_STRING);
            }
            $ws->setCellValue("E$n", $r->pagu);
            if (isset($rencana[$r->id])) {
                $ws->fromArray($rencana[$r->id], null, "F$n", true);
            }
            $ws->setCellValue("R$n", "=SUM(F$n:Q$n)");
            $ws->setCellValue("S$n", "=E$n-R$n");
        }
        $ws->getStyle('E2:S'.($rekening->count() + 1))->getNumberFormat()->setFormatCode('#,##0');

        return $wb;
    }

    /**
     * Baris yang dua belas bulannya kosong dilewati. Satu baris salah membatalkan seluruh penyimpanan.
     *
     * @return array<int, array{baris:int, status:string, kode:string, nama:string, pagu:?int, jumlah:?int, pesan:?string}>
     */
    public function proses(string $path, int $tahun, bool $simpan): array
    {
        $isi = $this->baca($path);
        $rekening = $this->rekening($tahun)->keyBy(fn (Rekening $r) => "{$r->tim->kode_sub}|{$r->kode}");
        $lama = $this->rak->rencana($rekening->pluck('id')->all());
        $hasil = $sah = $sudah = [];

        foreach ($isi as $nomor => $b) {
            $kode = Rekening::kode12(trim((string) $b['kode']));
            $kunci = trim((string) $b['sub'])."|$kode";
            $r = $rekening[$kunci] ?? null;
            $angka = array_map(fn ($v) => $this->rupiah($v), $b['bulan']);
            $jumlah = in_array(null, $angka, true) ? null : array_sum($angka);

            $pesan = match (true) {
                $r === null => 'Rekening tidak ada di anggaran tahun ini.',
                isset($sudah[$kunci]) => 'Rekening ini muncul dua kali.',
                $jumlah === null => 'Isian bulan harus angka rupiah bulat, 0 atau lebih.',
                $jumlah !== $r->pagu => 'Jumlah 12 bulan belum sama dengan pagu.',
                default => null,
            };
            $sudah[$kunci] = true;
            if ($pesan === null) {
                $sah[$r->id] = $angka;
            }
            $hasil[] = [
                'baris' => $nomor, 'kode' => (string) $kode, 'nama' => $r?->nama ?? trim((string) $b['nama']), 'pagu' => $r?->pagu,
                'jumlah' => $jumlah, 'pesan' => $pesan,
                'status' => $pesan !== null ? 'salah' : (! isset($lama[$r->id]) ? 'baru' : ($lama[$r->id] === $angka ? 'tetap' : 'berubah')),
            ];
        }
        abort_if($hasil === [], 422, 'Berkas tidak berisi isian target.');

        if ($simpan && ! in_array('salah', array_column($hasil, 'status'), true)) {
            DB::transaction(function () use ($sah) {
                foreach ($sah as $id => $bulan) {
                    $this->rak->simpan($id, $bulan);
                }
            });
        }

        return $hasil;
    }

    private function rekening(int $tahun)
    {
        return Rekening::with('tim')->where('tahun', $tahun)->get()
            ->sortBy([fn ($a, $b) => [$a->tim->kode_sub, $a->kode] <=> [$b->tim->kode_sub, $b->kode]])->values();
    }

    /** @return array<int, array{sub:mixed, kode:mixed, nama:mixed, bulan:array}> berindeks nomor baris Excel */
    private function baca(string $path): array
    {
        try {
            $pembaca = IOFactory::createReader('Xlsx');
            $pembaca->setReadDataOnly(true);
            $ws = $pembaca->load($path)->getSheet(0);
            $judul = array_map(fn ($v) => trim((string) $v), $ws->rangeToArray('A1:Z1', null, false, false, true)[1]);
            $kolom = array_map(fn ($j) => array_search($j, $judul, true), ['sub' => self::JUDUL[0], 'kode' => self::JUDUL[2], 'nama' => self::JUDUL[3]]);
            $bulan = array_map(fn ($j) => array_search($j, $judul, true), self::BULAN);
            $dikenal = ! in_array(false, $kolom, true) && ! in_array(false, $bulan, true);
            $akhir = $ws->getHighestDataRow();

            $baris = [];
            for ($n = 2; $dikenal && $n <= min($akhir, 2000); $n++) {
                $nilai = array_map(fn ($k) => $ws->getCell($k.$n)->getCalculatedValue(), $bulan);
                if (array_filter($nilai, fn ($v) => $v !== null && $v !== '') === []) {
                    continue;
                }
                $baris[$n] = array_map(fn ($k) => $ws->getCell($k.$n)->getCalculatedValue(), $kolom) + ['bulan' => $nilai];
            }
        } catch (Throwable) {
            abort(422, 'Berkas tidak dapat dibaca. Unggah templat Target Anggaran (.xlsx).');
        }
        abort_unless($dikenal, 422, 'Ini bukan templat Target Anggaran. Unduh templatnya dari halaman Target Anggaran.');
        abort_if($akhir > 2000, 422, 'Berkas terlalu panjang.');

        return $baris;
    }

    private function rupiah(mixed $v): ?int
    {
        if ($v === null || $v === '') {
            return 0;
        }

        return is_numeric($v) && $v >= 0 && $v <= 1e15 && floor((float) $v) == $v ? (int) $v : null;
    }
}
