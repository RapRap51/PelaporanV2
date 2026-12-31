/* Halaman masuk: formulir di kiri, sorotan singkat di kanan (disembunyikan di layar sempit). */
import { h } from '../inti/ui.js';

const gambar = isi => h`<span class="ikon" aria-hidden="true"><svg viewBox="0 0 64 64" fill="none" stroke="#fff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round">${isi}</svg></span>`;
const PETA = h`<path d="M32 56s17-15 17-29a17 17 0 10-34 0c0 14 17 29 17 29z"/><circle cx="32" cy="27" r="6"/>`;
const ALIR = h`<path d="M12 52V34M28 52V26M44 52V38"/><path d="M10 22l16-10 14 9 14-12"/><path d="M43 9h11v11"/>`;
const CENTANG = h`<path d="M32 7l21 8v15c0 14-9 23-21 27C20 53 11 44 11 30V15z"/><path d="M22 31l7 7 13-14"/>`;

const AGENDA = h`<rect x="10" y="14" width="44" height="40" rx="6"/><path d="M10 27h44M22 8v12M42 8v12M23 40l6 6 12-12"/>`;
const CETAK = h`<path d="M20 24V9h24v15M20 46h-9V25h42v21h-9"/><path d="M20 37h24v18H20z"/>`;
const KONTAK = h`<rect x="12" y="8" width="42" height="48" rx="6"/><circle cx="33" cy="25" r="7"/><path d="M22 45c1-7 5-10 11-10s10 3 11 10M6 18h10M6 32h10M6 46h10"/>`;

const SOROT = [
  ['Pantau Anggaran', 'Lihat pagu, pemakaian, dan sisanya dalam sekali pandang.', ALIR],
  ['Agenda Kegiatan', 'Daftarkan kegiatan dan ikuti statusnya sampai selesai.', AGENDA],
  ['Perjalanan Dinas', 'Rencanakan perjalanan, biayanya terhitung otomatis.', PETA],
  ['Dokumen Siap Cetak', 'Surat perjalanan, rincian biaya, dan kuitansi tersusun sendiri.', CETAK],
  ['SPJ dan BKU', 'Pertanggungjawaban tertata rapi dari pengajuan sampai selesai.', CENTANG],
  ['Data Penerima', 'Tambah banyak penerima sekaligus lewat satu berkas.', KONTAK],
];

/* Daftarnya digandakan agar bergulir tanpa putus; salinannya disembunyikan dari pembaca layar. */
const grup = salinan => h`<div class="grup" ${salinan ? 'aria-hidden="true"' : ''}>${SOROT.map(([fitur, teks, ikon]) => h`<div class="sorotan"><div><b>${fitur}</b><p>${teks}</p></div>${gambar(ikon)}</div>`)}</div>`;
export const halamanMasuk = sesiBerakhir => h`<div class="landas">
  <div class="landas-form">
    <p class="landas-merek"><img src="/tampilan/logo.svg" alt="" width="46" height="46"><b>Realisasi Anggaran</b><small>Pelaporan Pelaksanaan Pembangunan</small></p>
    <form id="fMasuk" data-kirim="masuk">
      <h1>Selamat Datang, Pelaporan!</h1><p class="sapa">Masuk untuk melanjutkan pekerjaan Anda.</p>
      ${sesiBerakhir ? h`<div class="alert info">Sesi berakhir. Masuk lagi; isian Anda tidak hilang.</div>` : ''}
      <div class="fld"><label for="mU">Nama pengguna</label><input class="inp" id="mU" name="username" autocomplete="username" autocapitalize="none" required></div>
      <div class="fld"><div class="baris-label"><label for="mS">Kata sandi</label><button type="button" data-aksi="lupa">Lupa kata sandi?</button></div>
        <input class="inp" id="mS" name="password" type="password" autocomplete="current-password" required></div>
      <button class="btn masukkan">Masuk</button>
      <p class="hint">Belum punya akun? Akun dibuat oleh admin.</p>
    </form>
  </div>
  <aside class="landas-sorot" aria-label="Fitur andalan"><div class="jalur">${grup(false)}${grup(true)}</div></aside>
</div>`;
