/* Monitoring Pegawai: tanggungan tiap pegawai di bawah Koordinator atau Ketua Tim. Hanya untuk dilihat. */
import { ambil } from '../inti/api.js';
import { h, rp, $ } from '../inti/ui.js';
import { judulBeranda, aksiBaru } from './kegiatan.js';
import { tautanTugas, warnaHari, lama } from './peringatan.js';

const SARING = [
  ['semua', 'Semua', () => true],
  ['ada', 'Ada tanggungan', p => p.tugas.length > 0],
  ['lambat', 'Terlambat', p => p.tugas.some(t => t.hari >= 7)],
  ['beres', 'Beres', p => p.tugas.length === 0],
];
const saring = { tab: 'semua', cari: '' };

const status = p => p.tugas.length === 0 ? ['ok', 'Beres'] : p.tugas[0].hari >= 7 ? ['bad', 'Terlambat'] : ['warn', 'Perlu dikerjakan'];

const butir = t => h`<a class="tugas" href="${tautanTugas(t)}"><span class="grow"><b>${t.judul}</b><small>${t.tugas}${t.mendesak ? ' • Mendesak' : ''}</small></span>
  <span class="kanan"><span class="chip ${warnaHari(t.hari)}">${lama(t.hari)}</span>${t.nominal === null ? '' : h`<small>${rp(t.nominal)}</small>`}</span></a>`;

const kartu = p => {
  const [warna, label] = status(p);
  const total = p.tugas.reduce((s, t) => s + (t.nominal ?? 0), 0);

  return h`<article class="card pegawai ${warna}">
    <header><span class="av w${p.id % 5 + 1}">${p.nama.slice(0, 2).toUpperCase()}</span><span class="grow"><b>${p.nama}</b><small>${p.tim}</small></span><span class="chip ${warna}">${label}</span></header>
    <div class="meta"><span>Tugas: <b>${p.tugas.length}</b></span><span>Paling lama: <b>${p.tugas.length ? lama(p.tugas[0].hari) : '-'}</b></span></div>
    <div class="isi">${p.tugas.length ? p.tugas.map(butir) : h`<p class="hint">Tidak ada tanggungan.</p>`}</div>
    <div class="total"><span>Total nilai SPJ</span><b>${rp(total)}</b></div>
    <p class="hint">${p.menunggu_lain ? `${p.menunggu_lain} pekerjaannya sedang menunggu orang lain.` : 'Tidak ada yang menunggu orang lain.'}</p>
    ${p.tugas.length ? h`<a class="btn" href="${tautanTugas(p.tugas[0])}">Lihat tugas terlama</a>` : ''}</article>`;
};

export default async function monitoring(_, ctx) {
  const data = await ambil(`monitoring?tahun=${ctx.tahun}`);
  const isi = () => {
    const q = saring.cari.toLowerCase();
    const [, , cocok] = SARING.find(s => s[0] === saring.tab);
    const L = data.pegawai.filter(p => cocok(p) && (!q || p.nama.toLowerCase().includes(q)));
    return L.length ? L.map(kartu) : h`<p class="hint">Tidak ada pegawai yang cocok.</p>`;
  };
  const gambar = () => { $('pegawai').innerHTML = [isi()].flat().map(x => x.s).join(''); };
  const tanpa = data.tanpa_penanggung.length;

  const html = h`${judulBeranda(ctx)}
  <section class="card"><div class="tahap">${SARING.map(([k, l, cocok]) => h`<button type="button" data-aksi="tab" data-tab="${k}" class="${saring.tab === k ? 'on' : ''}">${l} <i>${data.pegawai.filter(cocok).length}</i></button>`)}</div>
    <input class="inp cari" type="search" data-cari placeholder="Cari nama pegawai" aria-label="Cari nama pegawai" value="${saring.cari}"></section>
  ${tanpa ? h`<div class="alert warn">${tanpa} pekerjaan belum punya penanggung jawab (misalnya jenis belanja tanpa verifikator), sehingga tidak muncul pada pegawai mana pun.</div>` : ''}
  <div class="pegawai-grid" id="pegawai">${isi()}</div>`;

  return {
    html,
    siap: wadah => wadah.querySelector('[data-cari]').addEventListener('input', e => { saring.cari = e.target.value; gambar(); }),
    aksi: {
      ...aksiBaru(ctx),
      tab: el => {
        saring.tab = el.dataset.tab;
        el.parentElement.querySelectorAll('button').forEach(b => b.classList.toggle('on', b === el));
        gambar();
      },
    },
  };
}
