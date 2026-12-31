/* Sesi, menu, dan perpindahan layar. Alamat: #/nama/argumen */
import { ambil, kirim, pasangPenangan } from './inti/api.js';
import { $, h, toast, opsi, kunciHalaman } from './inti/ui.js';
import beranda from './layar/beranda.js';
import { halamanMasuk } from './layar/masuk.js';
import { ambilPeringatan, lonceng, aturPeringatan, bukaTutup, lupakanKecil } from './layar/peringatan.js';
import monitoring from './layar/monitoring.js';
import { daftarKegiatan, kegiatanDetail } from './layar/kegiatan.js';
import daftarSpj from './layar/spj-daftar.js';
import spjDetail from './layar/spj-detail.js';
import { spjBaru, spjUbah } from './layar/spj-form.js';
import bku from './layar/bku.js';
import penerima from './layar/penerima.js';
import pengaturan from './layar/pengaturan.js';
import akun from './layar/akun.js';
import anggaran from './layar/anggaran.js';
import kuitansi from './layar/kuitansi.js';
import kendali from './layar/kendali.js';
import rak, { sinkron } from './layar/rak.js';
import { perjadinBaru, perjadinDetail } from './layar/perjadin.js';
import perjadinDok from './layar/perjadin-dok.js';

const LAYAR = {
  beranda, monitoring, kegiatan: daftarKegiatan, 'kegiatan-detail': kegiatanDetail,
  spj: daftarSpj, 'spj-detail': spjDetail, 'spj-baru': spjBaru, 'spj-ubah': spjUbah,
  bku, penerima, pengaturan, akun, anggaran, kuitansi, kendali, rak, sinkron,
  'perjadin-baru': perjadinBaru, perjadin: perjadinDetail, 'perjadin-dok': perjadinDok,
};

/* Menu utama dan sub bar-nya: [layar, judul, fungsi yang melihatnya; kosong = semua] */
const MENU = [
  ['Beranda', [['beranda', 'Ringkasan'], ['kegiatan', 'Kegiatan'], ['monitoring', 'Monitoring Pegawai', ['koordinator', 'ketua_tim']]]],
  ['Pelaporan Keuangan', [['spj', 'SPJ'], ['bku', 'BKU']]],
  ['Target Anggaran', [['anggaran', 'Anggaran', ['admin', 'koordinator']], ['rak', 'Jadwal Bulanan'], ['sinkron', 'Capaian']]],
  ['Pengaturan', [['pengaturan', 'Umum', ['admin', 'koordinator']], ['penerima', 'Penerima'], ['akun', 'Akun', ['admin']]]],
];
/* Layar turunan yang namanya tidak diawali nama induknya. */
const INDUK = { perjadin: 'kegiatan', 'perjadin-baru': 'kegiatan', 'perjadin-dok': 'kegiatan', kuitansi: 'spj', kendali: 'spj' };
/* Halaman pratinjau cetak: lembarnya tidak selebar halaman, jadi tanpa sub bar. */
const CETAK = ['kuitansi', 'kendali', 'perjadin-dok'];
const induk = nama => INDUK[nama] ?? nama.split('-')[0];
const terlihat = anak => anak.filter(m => !m[2] || ctx.punya(...m[2]));
const tautan = (v, l, aktif) => h`<a href="#/${v}" class="${aktif ? 'on' : ''}" ${aktif ? 'aria-current="page"' : ''}>${l}</a>`;

function gambarSubbar(nama) {
  const kini = induk(nama);
  const anak = terlihat(MENU.find(([, a]) => a.some(m => m[0] === kini))?.[1] ?? []);
  const judul = $('app').querySelector('.ttl');
  if (!judul || anak.length < 2 || CETAK.includes(nama)) return; /* satu sub menu saja tidak perlu tab */
  judul.insertAdjacentHTML('afterend', h`<nav class="tab sub tanpa-cetak" aria-label="Sub menu">${anak.map(([v, l]) => tautan(v, l, v === kini))}</nav>`.s);
  sambungkan(judul.nextElementSibling);
}

/* Tab harus menyatu dengan kartu di bawahnya: pemberitahuan diletakkan di atas tab, dan bila tab pertama
   yang aktif, sudut kiri atas kartu pertama diluruskan, sedalam apa pun kartu itu berada. */
function sambungkan(nav) {
  let isi = nav.nextElementSibling;
  /* Wadah kosong (tempat formulir yang belum dibuka) tidak tampak, jadi dilewati. */
  const lewati = () => { while (isi && !isi.hasChildNodes()) isi = isi.nextElementSibling; };
  lewati();
  if (isi?.matches('.alert')) {
    while (isi?.matches('.alert')) { isi = isi.nextElementSibling; lewati(); }
    isi?.before(nav);
  }
  if (!isi) return;
  let kartu = isi;
  while (kartu && !kartu.matches('.card')) kartu = kartu.firstElementChild;
  if (nav.firstElementChild.classList.contains('on')) kartu?.classList.add('sambung');
}

let saya = null;
/* Pagu pertama sistem ini tahun 2027; sebelum itu yang dibuka tetap 2027. */
let tahun = Number(localStorage.getItem('tahun')) || Math.max(new Date().getFullYear(), 2027);
let layarKini = null;
let urutan = 0;

const ctx = {
  get saya() { return saya; },
  get tahun() { return tahun; },
  punya: (...f) => f.some(x => saya.fungsi.includes(x)),
  buka(nama, arg) {
    const tujuan = `#/${nama}${arg === undefined ? '' : '/' + arg}`;
    if (location.hash === tujuan) muat(); else location.hash = tujuan;
  },
  muat: () => muat(),
};

function alamat() {
  const [, nama = 'beranda', arg] = location.hash.split('/');
  return { nama: LAYAR[nama] ? nama : 'beranda', arg };
}

function gambarKepala() {
  const { nama } = alamat();
  const kini = induk(nama);
  $('menu').innerHTML = !saya ? '' : h`${MENU.map(([l, a]) => tautan(terlihat(a)[0][0], l, a.some(m => m[0] === kini)))}`.s;
  const y = new Date().getFullYear();
  const daftarTahun = [...new Set([y - 1, y, y + 1, tahun])].sort().map(t => [t, t]);
  $('siapa').innerHTML = !saya ? '' : h`<label class="pil">Tahun <select data-ubah="tahun" aria-label="Tahun anggaran">${opsi(daftarTahun, tahun)}</select></label>
    ${lonceng()}
    <details class="akun"><summary aria-label="Akun ${saya.nama}"><span class="av">${saya.nama.slice(0, 2).toUpperCase()}</span></summary>
    <div><span><b>${saya.nama}</b><small>${saya.username}</small></span><button class="btn ghost" data-aksi="ganti-sandi">Ganti kata sandi</button><button class="btn" data-aksi="keluar">Keluar</button></div></details>`.s;
}

async function muat() {
  if (!saya) return;
  const nomor = ++urutan;
  const { nama, arg } = alamat();
  gambarKepala();
  try {
    const layar = await LAYAR[nama](arg, ctx);
    if (nomor !== urutan) return; /* pengguna sudah pindah layar */
    layarKini = layar;
    $('app').innerHTML = layar.html.s;
    gambarSubbar(nama);
    layar.siap?.($('app'));
    /* Notifikasi menyusul; bila gagal, halaman tetap dipakai. */
    ambilPeringatan(tahun).then(d => { if (nomor === urutan) aturPeringatan(d); }, () => {});
  } catch (e) {
    if (nomor !== urutan || e.kode === 401 || e.kode === 423) return;
    layarKini = null;
    $('app').innerHTML = h`<section class="card"><h2>Belum dapat dibuka</h2><p>${e.message}</p><div class="aksi"><a class="btn ghost" href="#/beranda">‹ Kembali ke Beranda</a></div></section>`.s;
  }
}

/* ---------- masuk dan kata sandi: menutupi halaman, sehingga isian formulir tidak hilang ---------- */
function gerbang(isi) {
  const g = $('gerbang');
  g.innerHTML = isi.s;
  g.hidden = false;
  kunciHalaman(true);
  g.querySelector('input')?.focus();
}
const tutupGerbang = () => { $('gerbang').hidden = true; $('gerbang').innerHTML = ''; kunciHalaman(false); };

function layarMasuk() {
  if (!$('gerbang').hidden && $('gerbang').querySelector('#fMasuk')) return;
  gerbang(halamanMasuk(!!saya));
}

function layarSandi(wajib) {
  gerbang(h`<form class="card masuk" data-kirim="sandi"><h2>${wajib ? 'Buat kata sandi baru' : 'Ganti kata sandi'}</h2>
    ${wajib ? h`<div class="alert info">Akun Anda memakai kata sandi sementara. Ganti sebelum melanjutkan.</div>` : ''}
    <div class="fld"><label for="sL">Kata sandi ${wajib ? 'sementara' : 'lama'}</label><input class="inp" id="sL" name="lama" type="password" autocomplete="current-password" required></div>
    <div class="fld"><label for="sB">Kata sandi baru (minimal 10 karakter)</label><input class="inp" id="sB" name="baru" type="password" minlength="10" autocomplete="new-password" required></div>
    <div class="fld"><label for="sU">Ulangi kata sandi baru</label><input class="inp" id="sU" name="ulang" type="password" autocomplete="new-password" required></div>
    <div class="aksi"><button type="button" class="btn ghost" data-aksi="${wajib ? 'keluar' : 'tutup-gerbang'}">${wajib ? 'Keluar' : 'Batal'}</button><button class="btn">Simpan</button></div></form>`);
}

async function sudahMasuk(data) {
  if (saya && saya.id !== data.id) return location.reload(); /* akun lain: buang isian akun sebelumnya */
  if (data.harus_ganti) { saya = saya ?? data; return layarSandi(true); }
  const lanjutan = saya?.fungsi && !saya.harus_ganti;
  saya = await ambil('saya');
  tutupGerbang();
  gambarKepala();
  if (!lanjutan) await muat();
}

const UMUM_AKSI = {
  'ganti-sandi': () => layarSandi(false),
  'tutup-gerbang': tutupGerbang,
  notif: bukaTutup,
  lupa: () => toast('Minta kata sandi sementara kepada admin.'),
  keluar: async () => { await kirim('keluar'); lupakanKecil(); location.hash = ''; location.reload(); },
};
const UMUM_KIRIM = {
  masuk: async data => {
    const hasil = await kirim('masuk', { username: data.get('username'), password: data.get('password') });
    lupakanKecil(); /* masuk ulang menampilkan notifikasi lagi */
    await sudahMasuk(hasil);
  },
  sandi: async data => {
    if (data.get('baru') !== data.get('ulang')) return toast('Pengulangan kata sandi tidak sama.');
    await kirim('sandi', { lama: data.get('lama'), baru: data.get('baru') });
    toast('Kata sandi diganti.');
    saya = await ambil('saya');
    tutupGerbang();
    await muat();
  },
};
const UMUM_UBAH = {
  tahun: el => { tahun = Number(el.value); localStorage.setItem('tahun', tahun); muat(); },
};

/* ---------- satu pendengar untuk semua tombol, formulir, dan pilihan ---------- */
const sibuk = new WeakSet();
async function jalankan(el, tombol, fn) {
  if (sibuk.has(el)) return; /* ketukan ganda diabaikan */
  sibuk.add(el);
  if (tombol) tombol.disabled = true;
  try {
    await fn();
  } catch (e) {
    if (e.kode !== 423) toast(e.message);
    if (!e.kode && e.kode !== 0) console.error(e);
  } finally {
    sibuk.delete(el);
    if (tombol) {
      tombol.disabled = false;
      /* Tombol yang dimatikan kehilangan fokus; kembalikan agar pengguna papan ketik tidak tersesat. */
      if (document.activeElement === document.body && tombol.isConnected) tombol.focus({ preventScroll: true });
    }
  }
}

document.addEventListener('click', e => {
  const buka = document.querySelector('.akun[open]');
  if (buka && !buka.contains(e.target)) buka.open = false;
  const el = e.target.closest('[data-aksi]');
  if (!el) return;
  const fn = layarKini?.aksi?.[el.dataset.aksi] ?? UMUM_AKSI[el.dataset.aksi];
  if (fn) jalankan(el, el, () => fn(el));
});
document.addEventListener('submit', e => {
  const form = e.target.closest('[data-kirim]');
  if (!form) return;
  e.preventDefault();
  const fn = layarKini?.kirim?.[form.dataset.kirim] ?? UMUM_KIRIM[form.dataset.kirim];
  if (fn) jalankan(form, form.querySelector('button:not([type=button])'), () => fn(new FormData(form), form, e.submitter));
});
document.addEventListener('change', e => {
  if (e.target.matches('[data-berkas]')) e.target.parentElement.querySelector('[data-nama]').textContent = e.target.files[0]?.name ?? 'Belum ada berkas';
  const el = e.target.closest('[data-ubah]');
  if (!el) return;
  const fn = layarKini?.ubah?.[el.dataset.ubah] ?? UMUM_UBAH[el.dataset.ubah];
  if (fn) fn(el);
});
addEventListener('hashchange', async () => { await muat(); scrollTo(0, 0); });

pasangPenangan(layarMasuk, () => layarSandi(true));

(async () => {
  try {
    saya = await ambil('saya');
    await muat();
  } catch (e) {
    if (e.kode === 423) saya = null;
    else if (e.kode !== 401) {
      $('app').innerHTML = h`<section class="card masuk"><h2>Belum dapat dibuka</h2><p>${e.message}</p></section>`.s;
    }
  }
})();
