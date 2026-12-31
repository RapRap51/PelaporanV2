import { ambil } from '../inti/api.js';
import { h, rp, chip, POSISI } from '../inti/ui.js';
import { judulBeranda, aksiBaru } from './kegiatan.js';
import { kartuBagan, isiBagan } from './bagan.js';

let saringTim = '';

/* Warna batang sama di seluruh layar: rencana, dalam proses, realisasi. */
const BAGIAN = [['rencana', 'Rencana'], ['proses', 'Dalam proses'], ['realisasi', 'Realisasi']];
const lebar = (n, pagu) => Math.min(100, (n / Math.max(pagu, 1)) * 100);
const batang = (r, pagu) => h`<div class="batang3" role="img" aria-label="${BAGIAN.map(([k, l]) => `${l} ${rp(r[k])}`).join(', ')}">${BAGIAN.map(([k]) => h`<i class="w-${k}" style="width:${lebar(r[k], pagu)}%"></i>`)}</div>`;
const persen = (n, pagu) => `${((n / Math.max(pagu, 1)) * 100).toLocaleString('id-ID', { maximumFractionDigits: 1 })}% dari pagu`;

function status(r) {
  const terpakai = r.rencana + r.proses + r.realisasi;
  if (r.sisa_tersedia < 0) return ['Lewat pagu', 'bad'];
  if (!terpakai) return ['Belum dipakai', ''];
  return terpakai > r.pagu * 0.8 ? ['Menipis', 'warn'] : ['Berjalan', 'ok'];
}

export default async function beranda(_, ctx) {
  const [dasbor, tim, bulanan] = await Promise.all([ambil(`dasbor?tahun=${ctx.tahun}`), ambil('tim'), ambil(`rak?tahun=${ctx.tahun}`)]);
  const namaTim = id => tim.find(t => t.id === id)?.nama_tim ?? '-';
  const R = dasbor.rekening;
  const jumlah = k => R.reduce((s, r) => s + (r[k] ?? 0), 0);
  const T = Object.fromEntries(['pagu', 'pagu_murni', 'rencana', 'proses', 'realisasi', 'sisa_tersedia'].map(k => [k, jumlah(k)]));
  const dipakai = T.rencana + T.proses + T.realisasi;
  const selisih = T.pagu - T.pagu_murni;
  const timAda = tim.filter(t => R.some(r => r.tim_id === t.id));
  if (!timAda.some(t => String(t.id) === saringTim)) saringTim = '';

  const petak = () => h`<div class="petak">${R.filter(r => !saringTim || String(r.tim_id) === saringTim).map(r => {
    const [label, warna] = status(r);
    return h`<article><div class="row"><small>${r.kode}</small><span class="chip ${warna}">${label}</span></div>
      <h3>${r.nama}</h3><p class="sedang ${r.sisa_tersedia < 0 ? 'merah' : ''}">${rp(r.sisa_tersedia)}</p><small>sisa / ${rp(r.pagu)}</small>
      ${batang(r, r.pagu)}
      ${BAGIAN.map(([k, l]) => h`<div class="ket"><span><i class="w-${k}"></i>${l}</span><b>${rp(r[k])}</b></div>`)}
      ${r.per_tim.length ? h`<details><summary>Per Tim Kerja</summary>${r.per_tim.map(t => h`<div class="ket"><span><b>${namaTim(t.tim_id)}</b></span></div>${BAGIAN.map(([k, l]) => h`<div class="ket"><span>${l}</span><b>${rp(t[k])}</b></div>`)}`)}</details>` : ''}</article>`;
  })}</div>`;

  const html = h`${judulBeranda(ctx)}
  <div class="sorot">
    <section class="card"><small class="lbl">Pagu Anggaran</small><p class="besar">${rp(T.pagu)}</p>
      ${selisih === 0 ? h`<p class="hint">APBD Murni ${ctx.tahun}</p>` : h`<p class="hint">Setelah perubahan</p><div class="ket"><span>Pagu murni</span><b>${rp(T.pagu_murni)}</b></div><div class="ket"><span>Selisih</span><b>${selisih > 0 ? '+' : ''}${rp(selisih)}</b></div>`}</section>
    <section class="card"><small class="lbl">Pelaksanaan Anggaran</small><p class="besar">${rp(dipakai)}</p><p class="hint">${persen(dipakai, T.pagu)}</p>${batang(T, T.pagu)}
      ${BAGIAN.map(([k, l]) => h`<div class="ket"><span><i class="w-${k}"></i>${l}</span><b>${rp(T[k])}</b></div>`)}</section>
    <section class="card"><small class="lbl">Sisa Anggaran</small><p class="besar ${T.sisa_tersedia < 0 ? 'merah' : ''}">${rp(T.sisa_tersedia)}</p><p class="hint">${persen(T.sisa_tersedia, T.pagu)}</p>
      <div class="batang3"><i class="w-sisa" style="width:${Math.max(0, lebar(T.sisa_tersedia, T.pagu))}%"></i></div></section>
  </div>
  ${R.length === 0 ? h`<div class="alert warn">Belum ada pagu untuk tahun ${ctx.tahun}. Pilih tahun lain di kanan atas.</div>` : ''}
  ${R.length ? kartuBagan(bulanan, timAda, ctx.tahun) : ''}
  ${R.length ? h`<section class="card"><h2>Anggaran per rekening</h2>
    <div class="tahap">${[['', 'Semua'], ...timAda.map(t => [String(t.id), t.nama_tim])].map(([id, n]) => h`<button type="button" data-aksi="saring-tim" data-id="${id}" class="${saringTim === id ? 'on' : ''}" aria-pressed="${saringTim === id}">${n}</button>`)}</div>
    <div id="petak">${petak()}</div></section>` : ''}
  <section class="card"><h2>SPJ yang belum selesai</h2><div class="list">${dasbor.tertahan.length === 0 ? h`<p class="hint">Tidak ada.</p>` : dasbor.tertahan.map(t => h`<a class="it" href="#/spj-detail/${t.id}"><span class="grow"><b>${t.uraian}</b><small>${t.kegiatan} • ${rp(t.nominal)} • menunggu ${t.menunggu} • berkas di ${POSISI[t.posisi_berkas]}</small></span>${t.mendesak ? h`<span class="chip bad">Mendesak</span>` : ''}${chip(t.status)}</a>`)}</div></section>`;

  return {
    html,
    ubah: { 'bagan-tim': el => { document.getElementById('bagan').innerHTML = isiBagan(bulanan.filter(r => !el.value || String(r.tim_id) === el.value), ctx.tahun).s; } },
    aksi: {
      ...aksiBaru(ctx),
      'saring-tim': el => {
        saringTim = el.dataset.id;
        el.parentElement.querySelectorAll('button').forEach(b => { b.classList.toggle('on', b === el); b.setAttribute('aria-pressed', b === el); });
        document.getElementById('petak').innerHTML = petak().s;
      },
    },
  };
}
