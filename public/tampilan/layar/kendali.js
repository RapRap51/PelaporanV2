/* Lembar kendali kelengkapan SPJ, mengikuti susunan sistem lama. Status diambil dari data SPJ saat ini. */
import { ambil } from '../inti/api.js';
import { h, rp } from '../inti/ui.js';

const AKSI = { buat: 'SPJ dibuat', ubah: 'Diubah', unggah: 'Unggah dokumen', tidak_berlaku: 'Tidak berlaku', ajukan: 'Diajukan', verifikasi: 'Diverifikasi', validasi: 'Divalidasi', kembalikan: 'Dikembalikan', batal: 'Dibatalkan', kirim: 'Terkirim ke BKU', selesai: 'Selesai', koreksi: 'Koreksi', terima_berkas: 'Berkas diterima' };
/* Catatan kerja harian (unggah, ubah) tidak ikut dicetak: yang dikendalikan adalah perpindahan tahap. */
const TAHAP = ['buat', 'ajukan', 'verifikasi', 'validasi', 'kembalikan', 'kirim', 'selesai', 'koreksi', 'batal'];

export default async function kendali(id) {
  const s = await ambil(`spj/${id}`);
  const status = d => d.tidak_berlaku ? 'Tidak berlaku' : d.berkas_id ? 'Ada' : h`<b>Belum</b>`;

  const html = h`<div class="ttl tanpa-cetak"><div class="grow"><h1>Lembar kendali</h1></div><div class="menu"><a class="btn ghost" href="#/spj-detail/${s.id}">‹ Kembali ke SPJ ${s.id}</a><button class="btn" data-aksi="cetak">Cetak</button></div></div>
  <article class="lembar padat"><p class="tengah"><b><u>LEMBAR KENDALI KELENGKAPAN SPJ</u></b><br>${s.jenis_belanja.nama} • ${s.metode}</p>
    <table class="bio" style="margin:12px 0">${[['Nomor sistem', s.id], ['Kegiatan', s.kegiatan.judul], ['Uraian', s.uraian], ['Nominal', rp(s.nominal)]].map(([a, b]) => h`<tr><td style="width:40mm">${a}</td><td style="width:4mm">:</td><td>${b}</td></tr>`)}</table>
    <table class="kotak"><tr><th style="width:10mm">No.</th><th>Kelengkapan</th><th style="width:30mm">Status</th><th style="width:42mm">Keterangan</th></tr>
      ${s.dokumen.map((d, i) => h`<tr><td class="tengah">${String(i + 1).padStart(2, '0')}</td><td>${d.nama}</td><td class="tengah">${status(d)}</td><td>${d.tidak_berlaku ? d.alasan : d.fisik ? 'Fisik sudah dicek' : ''}</td></tr>`)}</table>
    <table class="kotak" style="margin-top:12px"><tr><th>Tahap</th><th style="width:50mm">Oleh</th><th style="width:40mm">Waktu</th></tr>
      ${s.riwayat.filter(r => TAHAP.includes(r.aksi)).map(r => h`<tr><td>${AKSI[r.aksi]}${r.catatan ? h`<br><i>${r.catatan}</i>` : ''}</td><td>${r.nama}</td><td>${waktu(r.created_at)}</td></tr>`)}</table></article>`;

  return { html, aksi: { cetak: () => window.print() } };
}
