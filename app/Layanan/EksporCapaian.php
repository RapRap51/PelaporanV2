<?php

namespace App\Layanan;

use App\Models\Rekening;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Unduhan Target Anggaran dan capaian sementara: angkanya sama dengan halaman Capaian. */
class EksporCapaian
{
    private const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public function __construct(private Rak $rak) {}

    public function buat(int $tahun, ?int $timId): Spreadsheet
    {
        $rekening = Rekening::with('tim')->where('tahun', $tahun)->when($timId, fn ($q) => $q->where('tim_id', $timId))
            ->orderBy('tim_id')->orderBy('kode')->get();
        $ids = $rekening->pluck('id')->all();
        [$rencana, $pakai] = [$this->rak->rencana($ids), $this->rak->pemakaian($ids)];

        // Tahun berjalan dihitung sampai bulan ini, tahun lain sampai akhir atau awal tahun.
        $kini = today();
        $sampai = $kini->year === $tahun ? $kini->month : ($kini->year > $tahun ? 12 : 1);

        $wb = new Spreadsheet;
        $this->ringkas($wb->getActiveSheet()->setTitle('Capaian'), $tahun, $sampai, $rekening, $rencana, $pakai);
        $this->perBulan($wb->createSheet()->setTitle('Per Bulan'), $rekening, $rencana, $pakai);
        $wb->setActiveSheetIndex(0);

        return $wb;
    }

    private function ringkas(Worksheet $ws, int $tahun, int $sampai, $rekening, array $rencana, array $pakai): void
    {
        $periode = self::BULAN[$sampai - 1]." $tahun";
        $ws->setCellValue('A1', "Capaian Sementara Target Anggaran $tahun");
        $ws->setCellValue('A2', "Target dan pemakaian s.d. $periode, menurut tanggal lunas SPJ. Diunduh ".Tanggal::panjang(today()).'.');
        $ws->fromArray(['Tim', 'Kode Rekening', 'Nama Rekening', 'Pagu', "Target s.d. $periode", 'Realisasi', 'Dalam Proses', '% Realisasi', 'Sisa Target', 'Sisa Pagu'], null, 'A4');

        $n = 4;
        foreach ($rekening as $r) {
            $n++;
            $this->teks($ws, $n, [$r->tim->nama_tim, $r->kode_rka, $r->nama]);
            $ws->setCellValue("D$n", $r->pagu);
            if (isset($rencana[$r->id])) {
                $ws->setCellValue("E$n", array_sum(array_slice($rencana[$r->id], 0, $sampai)));
                $ws->setCellValue("H$n", "=IF(E$n=0,\"-\",F$n/E$n)");
                $ws->setCellValue("I$n", "=E$n-F$n-G$n");
            }
            $ws->setCellValue("F$n", array_sum(array_slice($pakai[$r->id]['realisasi'], 0, $sampai)));
            $ws->setCellValue("G$n", array_sum(array_slice($pakai[$r->id]['proses'], 0, $sampai)));
            $ws->setCellValue("J$n", "=D$n-F$n-G$n");
        }

        $jml = $n + 1;
        $ws->setCellValue("A$jml", 'Jumlah');
        foreach (['D', 'E', 'F', 'G', 'I', 'J'] as $k) {
            $ws->setCellValue("$k$jml", $n > 4 ? "=SUM({$k}5:$k$n)" : 0);
        }
        $ws->setCellValue("H$jml", "=IF(E$jml=0,\"-\",F$jml/E$jml)");

        $this->rapikan($ws, 4, $jml, 'J', ['D' => 16, 'E' => 18, 'F' => 16, 'G' => 16, 'H' => 12, 'I' => 16, 'J' => 16]);
        $ws->getStyle("D5:J$jml")->getNumberFormat()->setFormatCode('#,##0');
        $ws->getStyle("H5:H$jml")->getNumberFormat()->setFormatCode('0.0%');
        $ws->getStyle("A$jml:J$jml")->getFont()->setBold(true);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);
    }

    private function perBulan(Worksheet $ws, $rekening, array $rencana, array $pakai): void
    {
        $ws->fromArray(['Tim', 'Kode Rekening', 'Nama Rekening', 'Baris', ...self::BULAN, 'Jumlah'], null, 'A1');
        $n = 1;
        foreach ($rekening as $r) {
            $isi = ['Target' => $rencana[$r->id] ?? null, 'Realisasi' => $pakai[$r->id]['realisasi'], 'Dalam proses' => $pakai[$r->id]['proses']];
            foreach ($isi as $baris => $angka) {
                $n++;
                $this->teks($ws, $n, [$r->tim->nama_tim, $r->kode_rka, $r->nama, $baris]);
                if ($angka !== null) {
                    $ws->fromArray($angka, null, "E$n", true);
                    $ws->setCellValue("Q$n", "=SUM(E$n:P$n)");
                }
            }
        }
        $this->rapikan($ws, 1, max($n, 2), 'Q', array_fill_keys(range('E', 'Q'), 14) + ['D' => 14]);
        $ws->getStyle('E2:Q'.max($n, 2))->getNumberFormat()->setFormatCode('#,##0');
    }

    /** Teks ditulis sebagai teks agar nama berawalan tanda sama dengan tidak dianggap rumus. */
    private function teks(Worksheet $ws, int $baris, array $isi): void
    {
        foreach ($isi as $i => $teks) {
            $ws->setCellValueExplicit(Coordinate::stringFromColumnIndex($i + 1).$baris, (string) $teks, DataType::TYPE_STRING);
        }
    }

    private function rapikan(Worksheet $ws, int $judul, int $akhir, string $kolomAkhir, array $lebar): void
    {
        foreach (['A' => 14, 'B' => 22, 'C' => 55] + $lebar as $k => $w) {
            $ws->getColumnDimension($k)->setWidth($w);
        }
        $ws->getStyle("A$judul:$kolomAkhir$judul")->getFont()->setBold(true);
        $ws->getStyle("C$judul:C$akhir")->getAlignment()->setWrapText(true);
        $ws->freezePane('D'.($judul + 1));
        $ws->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd($judul, $judul);
    }
}
