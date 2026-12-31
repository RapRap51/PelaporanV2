import { ambil } from '../inti/api.js';
import { h, rp, chip, opsi, STATUS, $ } from '../inti/ui.js';

let saringan = { tab: 'semua', status: '', jenis: '', cari: '' };

export default async function daftarSpj(_, ctx) {
  const [semua, tugas, jenis] = await Promise.all([ambil(`spj?tahun=${ctx.tahun}`), ambil(`spj?tugas=1&tahun=${ctx.tahun}`), ambil('jenis')]);

  const isi = () => {
    const q = saringan.cari.toLowerCase();
    const L = (saringan.tab === 'tugas' ? tugas : semua).filter(t =>
      (!saringan.status || t.status === saringan.status) && (!saringan.jenis || String(t.jenis_belanja_id) === saringan.jenis) &&
      (!q || [t.uraian, t.penerima?.nama, t.pemilik?.nama, t.kegiatan?.judul].join(' ').toLowerCase().includes(q)));
    return L.length === 0 ? h`<p class="hint">Tidak ada SPJ.</p>`
      : h`${L.map(t => h`<a class="it" href="#/spj-detail/${t.id}"><span class="grow"><b>${t.uraian}</b><small>${t.penerima?.nama ?? '-'} • ${rp(t.nominal)} • ${t.pemilik.nama}</small></span>${t.kegiatan.mendesak ? h`<span class="chip bad">Mendesak</span>` : ''}${chip(t.status)}</a>`)}`;
  };
  const gambar = () => { $('daftar').innerHTML = isi().s; };

  const html = h`<div class="ttl"><div class="grow"><h1>SPJ</h1><p>SPJ baru dibuat dari halaman kegiatannya.</p></div></div>
  <section class="card"><div class="tahap"><button data-aksi="tab" data-tab="semua" class="${saringan.tab === 'semua' ? 'on' : ''}">Semua</button><button data-aksi="tab" data-tab="tugas" class="${saringan.tab === 'tugas' ? 'on' : ''}">Perlu tindakan <i>${tugas.length}</i></button></div>
  <div class="kepT"><input class="inp cari" type="search" data-cari placeholder="Cari uraian, penerima, kegiatan" aria-label="Cari" value="${saringan.cari}">
    <select class="inp" data-ubah="status" aria-label="Status">${opsi(Object.entries(STATUS).map(([k, v]) => [k, v[0]]), saringan.status, 'Semua status')}</select>
    <select class="inp" data-ubah="jenis" aria-label="Jenis belanja">${opsi(jenis.map(j => [j.id, j.nama]), saringan.jenis, 'Semua jenis')}</select></div>
    <div class="list" id="daftar">${isi()}</div></section>`;

  return {
    html,
    siap: wadah => wadah.querySelector('[data-cari]').addEventListener('input', e => { saringan.cari = e.target.value; gambar(); }),
    aksi: { tab: el => { saringan.tab = el.dataset.tab; el.parentElement.querySelectorAll('button').forEach(b => b.classList.toggle('on', b === el)); gambar(); } },
    ubah: { status: el => { saringan.status = el.value; gambar(); }, jenis: el => { saringan.jenis = el.value; gambar(); } },
  };
}
