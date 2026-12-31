/* Lonceng notifikasi di kepala halaman. Isinya tugas yang belum selesai; hilang hanya bila pekerjaannya selesai. */
import { ambil } from '../inti/api.js';
import { h } from '../inti/ui.js';

export const ambilPeringatan = tahun => ambil(`peringatan?tahun=${tahun}`);
export const tautanTugas = t => `#/${t.jenis === 'spj' ? 'spj-detail' : 'kegiatan-detail'}/${t.id}`;
export const warnaHari = hari => hari >= 7 ? 'bad' : hari >= 3 ? 'warn' : '';
export const lama = hari => hari === 0 ? 'Hari ini' : `${hari} hari`;

/* Diingat selama tab peramban terbuka; masuk ulang menampilkan notifikasi lagi. */
const KECIL = 'notif-kecil';
let daftar = [];
let terbuka = false;
let sudahDitawarkan = false;

const butir = t => h`<a class="it" href="${tautanTugas(t)}" data-notif-butir>
  <span class="chip ${warnaHari(t.hari)}">${lama(t.hari)}</span>
  <span class="grow"><b>${t.judul}</b><small>${t.tugas} • ${t.giliran_saya ? 'giliran Anda' : `menunggu ${t.menunggu}`}${t.mendesak ? ' • Mendesak' : ''}</small></span></a>`;

const tombol = () => h`<button type="button" class="bulat" data-aksi="notif" aria-expanded="${terbuka ? 'true' : 'false'}" aria-controls="panelNotif" aria-label="Notifikasi, ${daftar.length} tugas menunggu">
  <svg class="ikn" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9a6 6 0 0 1 12 0c0 6 2 7 2 7H4s2-1 2-7"/><path d="M10 20a2 2 0 0 0 4 0"/></svg>${daftar.length ? h`<em>${daftar.length > 9 ? '9+' : daftar.length}</em>` : ''}</button>`;

/* Daftar sudah diurutkan server dari yang paling lama menunggu. */
const panel = () => h`<div id="panelNotif" class="panel" role="region" aria-label="Notifikasi" ${terbuka ? '' : 'hidden'}>
  <header><div class="grow"><b>Perlu segera dikerjakan (${daftar.length})</b><small>${daftar.length ? 'Yang paling lama menunggu di urutan pertama.' : 'Tidak ada tugas yang menunggu.'}</small></div>
    <button type="button" class="kecilkan" data-aksi="notif" aria-label="Kecilkan notifikasi" title="Kecilkan">−</button></header>
  <div class="list">${daftar.map(butir)}</div></div>`;

export const lonceng = () => h`<div class="notif">${tombol()}${panel()}</div>`;

const gambar = () => { const el = document.querySelector('.notif'); if (el) el.outerHTML = lonceng().s; };

export function aturPeringatan(baru) {
  daftar = baru;
  /* Sekali setiap halaman dimuat: tampilkan isinya, kecuali sudah dikecilkan. */
  if (!sudahDitawarkan) terbuka = daftar.length > 0 && !sessionStorage.getItem(KECIL);
  sudahDitawarkan = true;
  gambar();
}

function atur(buka) {
  terbuka = buka;
  if (buka) sessionStorage.removeItem(KECIL); else sessionStorage.setItem(KECIL, '1');
  const p = document.getElementById('panelNotif');
  if (p) p.hidden = !buka;
  document.querySelector('.notif .bulat')?.setAttribute('aria-expanded', buka);
}

export const bukaTutup = () => atur(!terbuka);
export const lupakanKecil = () => sessionStorage.removeItem(KECIL);

/* Ketukan di luar panel, pada salah satu tugas, atau tombol Esc mengecilkannya. */
document.addEventListener('click', e => {
  if (terbuka && (e.target.closest('[data-notif-butir]') || !e.target.closest('.notif'))) atur(false);
});
document.addEventListener('keydown', e => { if (e.key === 'Escape' && terbuka) atur(false); });
