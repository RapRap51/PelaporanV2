/* Dokumen cetak perjalanan dinas. Susunannya mengikuti sistem lama (Lampiran II Pergub Jatim 49/2024). */
import { ambil } from '../inti/api.js';
import { h, rp, tgl } from '../inti/ui.js';

const DOKUMEN = [['surat-tugas', 'Surat tugas'], ['spd', 'SPD'], ['uang-muka', 'Uang muka'], ['rincian', 'Rincian biaya'], ['tidak-menginap', 'Tidak menginap'], ['riil', 'Pengeluaran riil'], ['laporan', 'Laporan'], ['batal', 'Pembatalan']];
const ALAT = { dinas: 'Kendaraan dinas', pribadi: 'Kendaraan pribadi', sewa: 'Kendaraan sewa', umum: 'Angkutan umum' };
const KOMPONEN = { bbm: 'BBM', tol: 'Tol', transport: 'Transport', inap: 'Penginapan' };
const SATUAN = ['nol', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
const bilang = n => n < 12 ? SATUAN[n] : n < 20 ? `${SATUAN[n - 10]} belas` : n < 100 ? `${SATUAN[Math.floor(n / 10)]} puluh${n % 10 ? ' ' + SATUAN[n % 10] : ''}` : String(n);

export default async function perjadinDok(id, ctx) {
  const jenis = location.hash.split('/')[3] ?? 'spd';
  const d = await ambil(`perjadin/${id}/dokumen`);
  const t = d.perjalanan;
  const isi = v => v || '……………………';
  const titik = '……………';
  const ppk = d.ppk ?? {};
  const pemberi = d.pemberi ?? {};
  const nama = x => h`<b><u>${isi(x?.nama)}</u></b><br>NIP ${isi(x?.nip)}`;
  const kop = h`<div class="tengah"><b>PEMERINTAH PROVINSI JAWA TIMUR</b><br>${d.unit}</div><hr>`;
  const judul = s => h`<p class="tengah" style="margin:12px 0"><b><u>${s}</u></b></p>`;
  const kertas = (badan, tanda = '') => h`<article class="lembar padat">${tanda ? h`<span class="wm">${tanda}</span>` : ''}${badan}</article>`;
  /* Dokumen biaya bertanda PERKIRAAN sampai SPJ-nya dibuat. SPD ditandatangani sebelum berangkat, jadi tanpa tanda. */
  const lembar = (x, badan) => kertas(badan, x.ada_spj ? '' : 'PERKIRAAN');
  const biodata = baris => h`<table class="bio">${baris.map(([a, b]) => h`<tr><td style="width:45mm">${a}</td><td style="width:4mm">:</td><td>${b}</td></tr>`)}</table>`;
  const orang = x => [['Nama', x.nama], ['NIP', isi(x.nip)], ['Pangkat/Golongan', `${isi(x.pangkat)} (${isi(x.golongan)})`], ['Jabatan', isi(x.jabatan)]];
  const waktu = `${tgl(t.tgl_berangkat)}${t.tgl_kembali !== t.tgl_berangkat ? ` s.d. ${tgl(t.tgl_kembali)}` : ''}`;
  const spt = `${t.no_spt || titik} tanggal ${t.tgl_spt ? tgl(t.tgl_spt) : titik}`;
  const rupiah = n => h`<td class="kanan">${rp(n)}</td>`;

  const spd = x => {
    const pengikut = d.peserta.filter(y => y !== x);
    const no = (n, a, b) => h`<tr><td class="tengah" style="width:8mm">${n}</td><td style="width:70mm">${a}</td><td>${b}</td></tr>`;
    const tanda = h`<br>Kepala<br><br>(……………………)<br>NIP`;
    const tiba = (n, kota) => h`${n}. Tiba di: ${kota || titik}<br>Pada tanggal: ${titik}${tanda}`;
    const berangkat = (dari, ke) => h`Berangkat dari: ${dari || titik}<br>Ke: ${ke || titik}<br>Pada tanggal: ${titik}${tanda}`;
    return h`${kertas(h`${kop}<table class="bio" style="width:auto;margin-left:auto"><tr><td>Lembar ke</td><td>: ${titik}</td></tr><tr><td>Kode nomor</td><td>: ${titik}</td></tr><tr><td>Nomor</td><td>: ${titik}</td></tr></table>
      ${judul('SURAT PERJALANAN DINAS (SPD)')}
      <table class="kotak">${no(1, 'Pejabat Pembuat Komitmen', isi(ppk.nama))}${no(2, 'Nama/NIP pegawai yang melaksanakan perjalanan dinas', h`${x.nama}<br>NIP ${isi(x.nip)}`)}
      ${no(3, h`a. Pangkat dan golongan<br>b. Jabatan/instansi<br>c. Tingkat biaya perjalanan dinas`, h`a. ${isi(x.pangkat)} (${isi(x.golongan)})<br>b. ${isi(x.jabatan)} / ${isi(d.unit)}<br>c. ${x.tingkat}`)}
      ${no(4, 'Maksud perjalanan dinas', t.maksud)}${no(5, 'Alat angkut yang dipergunakan', ALAT[t.kendaraan])}
      ${no(6, h`a. Tempat berangkat<br>b. Tempat tujuan`, h`a. ${t.asal}<br>b. ${t.tujuan}`)}
      ${no(7, h`a. Lamanya perjalanan dinas<br>b. Tanggal berangkat<br>c. Tanggal harus kembali`, h`a. ${d.hari} (${bilang(d.hari)}) hari<br>b. ${tgl(t.tgl_berangkat)}<br>c. ${tgl(t.tgl_kembali)}`)}
      ${no(8, 'Pengikut', pengikut.length ? h`${pengikut.map((y, i) => h`${i + 1}. ${y.nama} (SPD tersendiri)<br>`)}` : '-')}
      ${no(9, h`Pembebanan anggaran<br>a. Instansi<br>b. Akun`, h`<br>a. ${isi(d.unit)}<br>b. ${d.akun}`)}
      ${no(10, 'Keterangan lain-lain', `Surat Tugas nomor ${spt}`)}</table>
      <div style="margin:14px 0 0 auto;width:70mm">Dikeluarkan di: ${isi(d.kedudukan)}<br>Tanggal: ${titik}<br><br>${isi(ppk.jabatan)},<div class="ttd"></div>${nama(ppk)}</div>`)}
    ${kertas(h`<table class="kotak"><tr><td style="width:50%"></td><td>I. Berangkat dari: ${t.asal}<br>(tempat kedudukan)<br>Ke: ${t.tujuan}<br>Pada tanggal: ${tgl(t.tgl_berangkat)}${tanda}</td></tr>
      <tr><td>${tiba('II', t.tujuan)}</td><td>${berangkat(t.tujuan, t.asal)}</td></tr>
      ${['III', 'IV', 'V'].map(n => h`<tr><td>${tiba(n)}</td><td>${berangkat()}</td></tr>`)}
      <tr><td>VI. Tiba di: ${t.asal}<br>(tempat kedudukan)<br>Pada tanggal: ${titik}<br><br>${isi(ppk.jabatan)},<div class="ttd"></div>${nama(ppk)}</td>
        <td>Telah diperiksa, dengan keterangan bahwa perjalanan tersebut di atas benar dilakukan atas perintahnya dan semata-mata untuk kepentingan jabatan dalam waktu yang sesingkat-singkatnya.<br><br>${isi(ppk.jabatan)},<div class="ttd"></div>${nama(ppk)}</td></tr>
      <tr><td colspan="2">VII. Catatan lain-lain</td></tr>
      <tr><td colspan="2">VIII. PERHATIAN: Pejabat Pembuat Komitmen yang menerbitkan SPD, pegawai yang melakukan perjalanan dinas, para pejabat yang mengesahkan tanggal berangkat/tiba, serta bendahara pengeluaran bertanggung jawab berdasarkan peraturan keuangan negara apabila negara menderita rugi akibat kesalahan, kelalaian, dan kealpaannya.</td></tr></table>`)}`;
  };

  const rincian = x => {
    const b = x.biaya;
    const baris = [['Uang harian', `${d.hari} hari`, b.harian], ['BBM', 'pulang-pergi', b.bbm], ['Tol', 'pulang-pergi', b.tol], ['Transport', 'pulang-pergi', b.transport],
      ['Penginapan', `${x.malam} malam${x.menginap ? '' : `, tidak menginap ${d.lumpsum_persen}%`}`, b.inap]].filter(y => y[2]);
    return lembar(x, h`${judul('RINCIAN BIAYA PERJALANAN DINAS')}${biodata([['Lampiran SPD nomor', titik], ['Surat Tugas', spt], ['Tujuan', t.tujuan], ['Waktu', waktu]])}
      <table class="kotak" style="margin-top:10px"><tr><th style="width:10mm">No.</th><th>Perincian biaya</th><th style="width:40mm">Jumlah</th></tr>
      ${baris.map(([a, ket, n], i) => h`<tr><td class="tengah">${i + 1}</td><td>${a}<br><small>${ket}</small></td>${rupiah(n)}</tr>`)}
      <tr><td></td><td><b>JUMLAH</b></td>${rupiah(b.total)}</tr><tr><td colspan="3"><i>Terbilang: ${x.terbilang}</i></td></tr></table>
      <table style="margin-top:14px"><tr><td style="width:50%">Telah dibayar sejumlah<br>${rp(b.total)}<br><br>${isi(d.bendahara?.jabatan)},<div class="ttd"></div>${nama(d.bendahara)}</td>
        <td>${isi(d.kedudukan)}, ${titik}<br>Telah menerima uang sejumlah<br>${rp(b.total)}<br><br>Yang menerima,<div class="ttd"></div>${nama(x)}</td></tr></table>
      <hr>${judul('PERHITUNGAN SPD RAMPUNG')}${biodata([['Ditetapkan sejumlah', rp(b.total)], ['Yang telah dibayar semula', titik], ['Sisa kurang/lebih', titik]])}
      <div style="margin:14px 0 0 auto;width:70mm">${isi(ppk.jabatan)},<div class="ttd"></div>${nama(ppk)}</div>`);
  };

  const tidakMenginap = x => lembar(x, h`${kop}${judul('SURAT PERNYATAAN TIDAK MENGGUNAKAN FASILITAS PENGINAPAN')}<p>Yang bertanda tangan di bawah ini:</p>${biodata(orang(x))}
    <p class="rata">menyatakan dengan sesungguhnya bahwa dalam melaksanakan perjalanan dinas berdasarkan Surat Tugas nomor ${spt} ke ${t.tujuan} pada tanggal ${waktu} selama ${x.malam} malam, saya tidak menggunakan fasilitas hotel atau tempat penginapan lainnya, sehingga diberikan biaya penginapan sebesar ${d.lumpsum_persen}% (${bilang(d.lumpsum_persen)} persen) dari tarif penginapan.</p>
    <p class="rata">Demikian surat pernyataan ini saya buat dengan sebenarnya dan apabila di kemudian hari terdapat kekeliruan, saya bersedia bertanggung jawab sesuai ketentuan peraturan perundang-undangan.</p>
    <table style="margin-top:18px"><tr><td style="width:50%">Mengetahui,<br>${isi(ppk.jabatan)},<div class="ttd"></div>${nama(ppk)}</td><td>${isi(d.kedudukan)}, ${titik}<br>Yang membuat pernyataan,<br><span class="meterai">Meterai</span><div class="ttd"></div>${nama(x)}</td></tr></table>`);

  const riil = x => lembar(x, h`${judul('DAFTAR PENGELUARAN RIIL')}<p>Yang bertanda tangan di bawah ini:</p>${biodata(orang(x))}
    <p class="rata">berdasarkan Surat Perjalanan Dinas (SPD) nomor ${titik} tanggal ${titik}, dengan ini kami menyatakan dengan sesungguhnya bahwa:</p>
    <p>1. Biaya di bawah ini yang tidak dapat diperoleh bukti pengeluarannya meliputi:</p>
    <table class="kotak"><tr><th style="width:10mm">No.</th><th>Uraian</th><th style="width:40mm">Jumlah</th></tr>
    ${x.riil.map((r, i) => h`<tr><td class="tengah">${i + 1}</td><td>${KOMPONEN[r.komponen]} — ${r.uraian}</td>${rupiah(r.nominal)}</tr>`)}
    <tr><td></td><td><b>JUMLAH</b></td>${rupiah(x.riil.reduce((s, r) => s + r.nominal, 0))}</tr></table>
    <p class="rata">2. Jumlah uang tersebut pada angka 1 di atas benar-benar dikeluarkan untuk pelaksanaan perjalanan dinas dimaksud dan apabila di kemudian hari terdapat kelebihan atas pembayaran, kami bersedia menyetorkan kelebihan tersebut ke Kas Daerah.</p>
    <p>Demikian pernyataan ini kami buat dengan sebenarnya, untuk dipergunakan sebagaimana mestinya.</p>
    <table style="margin-top:14px"><tr><td style="width:50%">Mengetahui/menyetujui,<br>${isi(ppk.jabatan)},<div class="ttd"></div>${nama(ppk)}</td><td>${isi(d.kedudukan)}, ${titik}<br>Pelaksana SPD,<div class="ttd"></div>${nama(x)}</td></tr></table>`);

  /* Dokumen satu per perjalanan; dibuat atas nama peserta pertama bila perlu satu penanda tangan. */
  const semuaOrang = h`${d.peserta.map((x, i) => h`<table class="bio" style="margin-bottom:6px"><tr><td style="width:7mm">${i + 1}.</td><td style="width:38mm">Nama</td><td style="width:4mm">:</td><td>${x.nama}</td></tr>${orang(x).slice(1).map(([a, b]) => h`<tr><td></td><td>${a}</td><td>:</td><td>${b}</td></tr>`)}</table>`)}`;
  const blokTanda = (atas, x) => h`<div style="margin:16px 0 0 auto;width:75mm">${atas}<div class="ttd"></div>${nama(x)}</div>`;

  const suratTugas = () => kertas(h`${kop}<p class="tengah"><b>SURAT TUGAS</b><br>NOMOR ${t.no_spt || titik}</p>
    <table class="bio" style="margin-top:12px"><tr><td style="width:22mm">Dasar</td><td style="width:4mm">:</td><td class="rata">${isi(t.dasar)}</td></tr></table>
    <p class="tengah" style="margin:12px 0">MEMERINTAHKAN:</p>
    <table class="bio"><tr><td style="width:22mm">Kepada</td><td style="width:4mm">:</td><td>${semuaOrang}</td></tr>
      <tr><td>Untuk</td><td>:</td><td>1. ${t.maksud} di ${t.tujuan} pada tanggal ${waktu};<br>2. melaporkan hasil pelaksanaan tugas kepada pemberi tugas; dan<br>3. melaksanakan tugas ini dengan penuh tanggung jawab.</td></tr></table>
    ${blokTanda(h`${isi(d.kedudukan)}, ${t.tgl_spt ? tgl(t.tgl_spt) : titik}<br>${isi(pemberi.jabatan)},`, pemberi)}
    <p class="tanpa-cetak"><small>Draf isi untuk disalin ke TNDE. Nomor dan surat resminya terbit dari TNDE atau E-SPT.</small></p>`, 'DRAF');

  const uangMuka = () => {
    const total = d.peserta.reduce((s, x) => s + x.biaya.total, 0);
    const komponen = x => [['Uang harian', x.biaya.harian], ['BBM', x.biaya.bbm], ['Tol', x.biaya.tol], ['Transport', x.biaya.transport], ['Penginapan', x.biaya.inap]].filter(y => y[1]);
    return kertas(h`${kop}<p class="tengah"><b><u>RINCIAN PERKIRAAN BIAYA PERJALANAN DINAS</u></b><br>(Lampiran Permohonan Uang Muka)</p>
      ${biodata([['Maksud', t.maksud], ['Tujuan', `${t.asal} – ${t.tujuan}`], ['Waktu', `${waktu} (${d.hari} hari)`]])}
      <table class="kotak" style="margin-top:10px"><tr><th style="width:10mm">No.</th><th>Nama / NIP</th><th>Komponen</th><th style="width:36mm">Jumlah</th></tr>
      ${d.peserta.map((x, i) => komponen(x).map(([a, n], k, semua) => h`<tr>${k ? '' : h`<td class="tengah" rowspan="${semua.length}">${i + 1}</td><td rowspan="${semua.length}">${x.nama}<br>NIP ${isi(x.nip)}</td>`}<td>${a}</td>${rupiah(n)}</tr>`))}
      <tr><td colspan="3"><b>JUMLAH</b></td>${rupiah(total)}</tr></table>
      ${blokTanda(h`${isi(d.kedudukan)}, ${titik}<br>Yang mengajukan,`, d.peserta[0])}`, 'ESTIMASI');
  };

  /* Bagian hasil diketik di layar sebelum dicetak, atau diisi tangan; tidak disimpan. */
  const isian = label => h`<div class="isian" contenteditable="true" role="textbox" aria-multiline="true" aria-label="${label}"></div>`;
  const laporan = () => {
    const bagian = (n, judulBagian, badan) => h`<p style="margin:10px 0 4px"><b>${n}. ${judulBagian}</b></p><div style="margin-left:7mm">${badan}</div>`;
    return kertas(h`<p class="tengah"><b><u>LAPORAN PERJALANAN DINAS</u></b></p>
      ${biodata([['Kepada', `Yth. ${isi(pemberi.jabatan)}`], ['Dari', d.peserta[0].nama], ['Tanggal', titik], ['Perihal', `Laporan Perjalanan Dinas ke ${t.tujuan}`]])}<hr>
      ${bagian('I', 'Dasar', h`${isi(t.dasar)}<br>Surat Tugas nomor ${spt}`)}${bagian('II', 'Maksud dan Tujuan', t.maksud)}${bagian('III', 'Waktu dan Tempat', `${waktu} di ${t.tujuan}`)}
      ${bagian('IV', 'Pelaksana', d.peserta.map((x, i) => h`${i + 1}. ${x.nama} — ${isi(x.jabatan)}<br>`))}
      ${bagian('V', 'Kegiatan dan Hasil', isian('Kegiatan dan hasil'))}${bagian('VI', 'Tindak Lanjut / Saran', isian('Tindak lanjut atau saran'))}
      ${bagian('VII', 'Penutup', 'Demikian laporan ini disampaikan untuk menjadi bahan periksa.')}
      ${blokTanda(h`${isi(d.kedudukan)}, ${titik}<br>Pelaksana,`, d.peserta[0])}`);
  };

  const batal = () => kertas(h`${kop}${judul('SURAT PERNYATAAN PEMBATALAN PERJALANAN DINAS')}<p>Yang bertanda tangan di bawah ini:</p>
    ${biodata([['Nama', isi(ppk.nama)], ['NIP', isi(ppk.nip)], ['Jabatan', isi(ppk.jabatan)]])}
    <p class="rata">menyatakan dengan sesungguhnya bahwa perjalanan dinas atas nama ${d.peserta.map(x => x.nama).join(', ')} berdasarkan Surat Tugas nomor ${spt} ke ${t.tujuan} dibatalkan karena ……………………………………………… di luar kemampuan yang bersangkutan.</p>
    <p class="rata">Biaya yang telah dikeluarkan dan tidak dapat dikembalikan dibebankan sesuai ketentuan.</p>
    ${blokTanda(h`${isi(d.kedudukan)}, ${titik}<br>${isi(ppk.jabatan)},`, ppk)}`);

  const sekali = [d.peserta.slice(0, 1)];
  const susun = {
    'surat-tugas': [...sekali, suratTugas],
    'uang-muka': [...sekali, uangMuka],
    laporan: [...sekali, laporan],
    batal: [...sekali, batal],
    spd: [d.peserta, spd],
    rincian: [d.peserta, rincian],
    'tidak-menginap': [d.peserta.filter(x => !x.menginap && x.malam > 0), tidakMenginap],
    riil: [d.peserta.filter(x => x.riil.length), riil],
  };
  const [siapa, buat] = susun[jenis] ?? susun.spd;

  const html = h`<div class="ttl tanpa-cetak"><div class="grow"><h1>Dokumen perjalanan</h1></div><div class="menu"><a class="btn ghost" href="#/perjadin/${id}">‹ Kembali ke rencana perjalanan</a>${siapa.length ? h`<button class="btn" data-aksi="cetak">Cetak</button>` : ''}</div></div>
    <div class="aksi kiri tanpa-cetak">${DOKUMEN.map(([k, l]) => h`<a class="btn ${k === jenis ? '' : 'ghost'} kecil" href="#/perjadin-dok/${id}/${k}">${l}</a>`)}</div>
    ${d.ppk ? '' : h`<div class="alert warn tanpa-cetak">Pejabat penandatangan belum diisi. Minta Admin mengisinya di menu Pengaturan.</div>`}
    ${siapa.length ? siapa.map(buat) : h`<p class="hint">Tidak ada peserta yang memerlukan dokumen ini.</p>`}`;

  return { html, aksi: { cetak: () => window.print() } };
}
