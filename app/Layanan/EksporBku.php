<?php

namespace App\Layanan;

use App\Models\Spj;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Lembar BKU 54 kolom, susunannya sama dengan BKU 2025 (lihat lembarBKU di sistem lama). */
class EksporBku
{
    public const KOLOM = ['STATUS', 'CHECKLIST KETUA TIM', 'CHECKLIST KOORDINATOR', 'Bulan', 'No.', 'Tanggal Lunas Bayar', 'No. Bukti', 'KODE REKENING', 'PROGRAM', 'KEGIATAN', 'URAIAN', 'PENERIMAAN', 'KET', 'PENGELUARAN TUNAI', 'PENGELUARAN TRANSFER', 'SHADOW', 'TERBILANG', 'SALDO TUNAI', 'PENGADAAN BARJAS', 'PENERIMA', 'NO. SPT', 'TGL. SPT', 'DALAM RANGKA', 'TEMPAT TUJUAN', 'TGL. BERANGKAT', 's.d.', 'TGL. KEMBALI', 'Jml Hari', 'Inap (malam)', 'Terbilang1', 'Alat Angkutan', 'PPh 21 (%)', 'PPh 21 (Rp)', 'PPh 22 (Rp)', 'PPh 23 (Rp)', 'PPn (Rp)', 'PPh 4 (2)', 'Total Pungut Pajak', 'Setor PPh 21', 'Setor PPh 22', 'Setor PPh 23', 'Setor PPn', 'Total Setor Pajak', 'Honor, Sidang (Rp)', 'Uang Harian (Rp)', 'Transport (Tiket/ BBM) (Rp)', 'Sewa (Rp)', 'TOL, transport lokal (Rp)', 'Penginapan (Rp)', 'Uang Representasi (Rp)', 'Penerimaan Bersih', 'UNTUK KUITANSI', 'Tanggal Penagihan', 'UNTUK PENYERAPAN'];

    private const LEBAR = [11, 11, 13, 11, 7, 13, 20, 17, 9, 10, 44, 14, 9, 15, 15, 14, 34, 14, 15, 26, 18, 13, 44, 24, 14, 5, 14, 8, 8, 12, 20];

    public function __construct(private DraftBku $draft) {}

    /** @param int[]|null $ids hanya baris ini; null = semua baris pada periode. */
    public function buat(int $tahun, ?int $bulan, ?array $ids = null): Spreadsheet
    {
        Sumberdaya::lega();

        $baris = $this->draft->baris($tahun, $bulan);
        if ($ids !== null) {
            $baris = $baris->whereIn('id', $ids)->values();
        }
        $petugas = $this->petugas($baris);

        $wb = new Spreadsheet;
        $ws = $wb->getActiveSheet()->setTitle("BKU TAMPIL $tahun");
        $this->teks($ws, 'A1', "BUKU KAS UMUM TAHUN ANGGARAN $tahun");
        $ws->fromArray(self::KOLOM, null, 'A2');
        $ws->getStyle('A1:BB2')->getFont()->setBold(true);
        $ws->getStyle('A2:BB2')->getAlignment()->setWrapText(true)->setHorizontal('center')->setVertical('center');
        foreach (self::KOLOM as $i => $_) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth(self::LEBAR[$i] ?? 14);
        }

        $r = 4;
        foreach ($baris as $spj) {
            $this->isi($ws, $r++, $spj, $petugas[$spj->id] ?? '');
        }

        if ($baris->isNotEmpty()) {
            $akhir = $r - 1;
            $this->teks($ws, "K$r", 'JUMLAH');
            foreach (['N', 'O', 'P', 'AL', 'AQ', 'AY'] as $k) {
                $ws->setCellValue("$k$r", "=SUM({$k}4:$k$akhir)");
            }
            $ws->getStyle("A$r:BB$r")->getFont()->setBold(true);
            foreach (['F', 'V', 'Y', 'AA', 'BA'] as $k) {
                $ws->getStyle("{$k}4:$k$akhir")->getNumberFormat()->setFormatCode('d mmmm yyyy');
            }
            foreach (['L', 'N', 'O', 'P', 'R', 'S', 'AG:AY'] as $k) {
                [$a, $b] = array_pad(explode(':', $k), 2, $k);
                $ws->getStyle("{$a}4:$b$r")->getNumberFormat()->setFormatCode('#,##0;-#,##0;-');
            }
        }
        $ws->freezePane('H3');
        $ws->setAutoFilter('A2:BB2');

        return $wb;
    }

    private function isi(Worksheet $ws, int $r, Spj $spj, string $petugas): void
    {
        $rinci = $spj->rincian ?? [];
        $penerima = $spj->penerima_nama ?? $spj->penerima?->nama ?? '';
        [$program, $kegiatan] = self::kodeKegiatan($spj);

        $this->teks($ws, "A$r", $petugas);
        $ws->setCellValueExplicit("B$r", true, DataType::TYPE_BOOL);
        $this->teks($ws, "D$r", Tanggal::BULAN[$spj->tgl_lunas->month]);
        $this->tanggal($ws, "F$r", $spj->tgl_lunas->format('Y-m-d'));
        $this->teks($ws, "H$r", $spj->rekening->kode);
        $ws->setCellValue("I$r", $program);
        $this->teks($ws, "J$r", $kegiatan);
        $this->teks($ws, "K$r", $spj->uraian);
        $this->teks($ws, "M$r", $spj->bayar === 'TUNAI' ? 'TUNAI' : '');
        $ws->setCellValue("N$r", "=IF(M$r=\"TUNAI\",S$r+SUM(AR$r:AX$r),0)");
        $ws->setCellValue("O$r", "=IF(M$r=\"\",S$r+SUM(AR$r:AX$r),0)");
        $ws->setCellValue("P$r", "=N$r+O$r");
        $this->teks($ws, "Q$r", Terbilang::dari($spj->nominal));

        // SPJ dari perjalanan dinas punya komponen; yang diisi manual masuk Uang Harian.
        $kolomNominal = match ($spj->jenisBelanja->grup) {
            'honor' => 'AR',
            'perjadin' => 'AS',
            default => $spj->jenisBelanja->kode === 'tenaga_ahli' ? 'AR' : 'S',
        };
        if ($spj->komponen) {
            foreach (['AS' => 'harian', 'AT' => 'transport', 'AV' => 'tol', 'AW' => 'inap'] as $kolom => $bagian) {
                $ws->setCellValue("$kolom$r", $spj->komponen[$bagian]);
            }
        } else {
            $ws->setCellValue("$kolomNominal$r", $spj->nominal);
        }

        $this->teks($ws, "T$r", $penerima);
        $this->teks($ws, "U$r", $rinci['no_spt'] ?? '');
        $this->tanggal($ws, "V$r", $rinci['tgl_spt'] ?? null);
        $this->teks($ws, "W$r", $rinci['rangka'] ?? '');
        $this->teks($ws, "X$r", $rinci['tempat'] ?? '');

        $a = $rinci['tgl_a'] ?? null;
        $b = ($rinci['tgl_b'] ?? null) ?: $a;
        if ($a) {
            $lama = (int) CarbonImmutable::parse($a)->diffInDays($b) + 1;
            $this->tanggal($ws, "Y$r", $a);
            $this->teks($ws, "Z$r", $b !== $a ? 's.d.' : '');
            $this->tanggal($ws, "AA$r", $b);
            $ws->setCellValue("AB$r", "=AA$r-Y$r+1");
            $ws->setCellValue("AC$r", "=AA$r-Y$r");
            $this->teks($ws, "AD$r", $lama > 1 ? Terbilang::dari($lama - 1) : 'nol');
        }
        $this->teks($ws, "AE$r", $rinci['alat'] ?? '');

        $ws->setCellValue("AL$r", "=SUM(AG$r:AK$r)");
        foreach (['AM' => 'AG', 'AN' => 'AH', 'AO' => 'AI', 'AP' => 'AJ', 'AQ' => 'AL'] as $setor => $pungut) {
            $ws->setCellValue("$setor$r", "=$pungut$r");
        }
        $ws->setCellValue("AY$r", "=N$r+O$r-AQ$r");

        $this->teks($ws, "AZ$r", self::untukKuitansi($spj));
        $this->teks($ws, "BB$r", self::kodeSerapan($spj));
        $ws->getStyle("K$r")->getAlignment()->setWrapText(true);
    }

    /** Isi kolom "UNTUK KUITANSI"; dipakai juga oleh kuitansi cetak. */
    public static function untukKuitansi(Spj $spj): string
    {
        $rinci = $spj->rincian ?? [];
        $a = $rinci['tgl_a'] ?? null;
        $tanggal = $a ? Tanggal::rentang(CarbonImmutable::parse($a), CarbonImmutable::parse(($rinci['tgl_b'] ?? null) ?: $a)) : null;
        // Uraian dari templat sudah memuat tanggalnya; jangan diulang.
        if ($tanggal && str_contains($spj->uraian, $tanggal)) {
            $tanggal = null;
        }
        $penerima = $spj->penerima_nama ?? $spj->penerima?->nama ?? '';

        // Uraian dari BKU lama sering sudah memuat "a.n <penerima>"; jangan dicetak dua kali.
        $nama = implode('\s+', array_map(fn ($k) => preg_quote($k, '/'), preg_split('/\s+/', $penerima, -1, PREG_SPLIT_NO_EMPTY)));
        $sudah = $nama !== '' && preg_match('/\ba\.n\.?\s*'.$nama.'/iu', $spj->uraian);

        return implode(' ', array_filter([$spj->uraian, $tanggal, $rinci['rangka'] ?? null, $sudah ? null : "a.n $penerima"]));
    }

    /** Isi kolom "UNTUK PENYERAPAN". */
    public static function kodeSerapan(Spj $spj): string
    {
        [$program, $kegiatan] = self::kodeKegiatan($spj);

        return "4.1.$program.$kegiatan.{$spj->rekening->kode}";
    }

    /** @return array{int, string} nomor program dan kode kegiatan dari kode sub kegiatan tim pemilik rekening. */
    private static function kodeKegiatan(Spj $spj): array
    {
        $sub = explode('.', $spj->rekening->tim->kode_sub);

        return [(int) $sub[2], "{$sub[3]}.{$sub[4]}.".substr($sub[5], -2)];
    }

    /** Nama panggilan verifikator terakhir tiap SPJ. */
    private function petugas(Collection $baris): array
    {
        return DB::table('riwayat')->join('users', 'users.id', '=', 'riwayat.user_id')
            ->whereIn('spj_id', $baris->pluck('id'))->where('aksi', 'verifikasi')->orderBy('riwayat.id')
            ->get(['spj_id', 'users.nama'])
            ->mapWithKeys(fn ($x) => [$x->spj_id => preg_split('/[\s,]+/', trim($x->nama))[0]])->all();
    }

    /** Teks selalu ditulis sebagai teks, sehingga isian berawalan "=" tidak menjadi rumus. */
    private function teks(Worksheet $ws, string $sel, string $isi): void
    {
        if ($isi !== '') {
            $ws->setCellValueExplicit($sel, $isi, DataType::TYPE_STRING);
        }
    }

    private function tanggal(Worksheet $ws, string $sel, ?string $iso): void
    {
        if ($iso) {
            $ws->setCellValue($sel, Date::PHPToExcel(CarbonImmutable::parse($iso, 'UTC')));
        }
    }
}
