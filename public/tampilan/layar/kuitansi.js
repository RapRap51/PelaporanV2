import { ambil } from '../inti/api.js';
import { h, rp, tgl } from '../inti/ui.js';

export default async function kuitansi(id) {
  const k = await ambil(`spj/${id}/kuitansi`);
  const P = k.pejabat ?? {};
  const isi = v => v || '……………………';
  const orang = (x, judul) => h`${judul}<br>${isi(x?.jabatan)}<div class="ttd"></div><b><u>${isi(x?.nama)}</u></b><br>NIP ${isi(x?.nip)}`;
  const baris = (a, b) => h`<tr><td style="width:40mm">${a}</td><td style="width:4mm">:</td><td>${b}</td></tr>`;

  const html = h`<div class="ttl tanpa-cetak"><div class="grow"><h1>Kuitansi</h1></div><div class="menu"><a class="btn ghost" href="#/spj-detail/${id}">‹ Kembali ke SPJ</a><button class="btn" data-aksi="cetak">Cetak</button></div></div>
  ${k.pejabat ? '' : h`<div class="alert warn tanpa-cetak">Pejabat penandatangan belum diisi. Minta Admin mengisinya di menu Pengaturan.</div>`}
  <article class="lembar">${k.draf ? h`<span class="wm">DRAF</span>` : ''}
    <div class="tengah"><b>PEMERINTAH PROVINSI JAWA TIMUR</b><br>${P.unit_nama}</div><hr>
    <table style="width:auto;margin-left:auto;font-size:.85em">${[['Tahun anggaran', k.tahun], ['No. BKU', '……'], ['No. bukti', '……………'], ['Kode rekening', k.kode_serapan]].map(([a, b]) => h`<tr><td>${a}</td><td>:</td><td>${b}</td></tr>`)}</table>
    <p class="tengah" style="margin:16px 0"><b><u>KUITANSI</u></b></p>
    <table>${baris('Sudah terima dari', `Kuasa Pengguna Anggaran ${P.unit_nama ?? ''}`)}${baris('Uang sejumlah', h`<b><i>${k.terbilang}</i></b>`)}${baris('Untuk pembayaran', k.untuk)}</table>
    <p style="margin:16px 0;border:1.5px solid #000;display:inline-block;padding:6px 18px"><b>${rp(k.nominal)}</b></p>
    <table class="tengah" style="margin-top:22px"><tr><td style="width:50%">${orang(P.ppk, 'Setuju dibayar,')}</td>
      <td>${isi(P.kedudukan)}, ……………<br>Yang menerima,<div class="ttd"></div><b><u>${isi(k.penerima.nama)}</u></b>${k.penerima.nip ? h`<br>NIP ${k.penerima.nip}` : ''}</td></tr>
      <tr><td colspan="2" style="padding-top:18px">${orang(P.bendahara, h`Lunas dibayar${k.tgl_lunas ? ` tanggal ${tgl(k.tgl_lunas)}` : ''},`)}</td></tr></table></article>`;

  return { html, aksi: { cetak: () => window.print() } };
}
