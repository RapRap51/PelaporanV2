/* Bagan Beranda: target dan realisasi per bulan. Target sebagai tabung abu-abu, realisasi mengisinya dengan gradasi biru-hijau, bulan berjalan disorot biru. */
import { h, rp, opsi, NAMA_BULAN } from '../inti/ui.js';

const jumlah = a => a.reduce((s, v) => s + v, 0);
const ringkas = n => {
  const [v, s] = n >= 1e9 ? [n / 1e9, ' M'] : n >= 1e6 ? [n / 1e6, ' jt'] : n >= 1e3 ? [n / 1e3, ' rb'] : [n, ''];
  return v.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + s;
};
/* Jarak garis bantu yang bulat: 1, 2, 2.5, atau 5 kali pangkat sepuluh. */
function langkah(maks) {
  const kasar = (maks || 4e6) / 4, p = 10 ** Math.floor(Math.log10(kasar));
  return [1, 2, 2.5, 5, 10].find(k => k * p >= kasar) * p;
}

export function isiBagan(baris, tahun) {
  const kini = new Date().getFullYear() === tahun ? new Date().getMonth() : -1;
  const target = NAMA_BULAN.map((_, i) => jumlah(baris.map(r => r.bulan?.[i] ?? 0)));
  const nyata = NAMA_BULAN.map((_, i) => jumlah(baris.map(r => r.realisasi[i])));
  const s = langkah(Math.max(...target, ...nyata));
  const tinggi = v => (v / (s * 4) * 100).toFixed(2) + '%';
  const T = jumlah(target), N = jumlah(nyata);
  const kosong = baris.filter(r => !r.bulan).length;

  return h`<p class="bagan-angka"><b>${rp(N)}</b><span class="chip acc">${T ? (N / T * 100).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '% dari target ' + rp(T) : 'Target belum diisi'}</span></p>
    <div class="bagan-kunci"><span><i class="t"></i>Target</span><span><i class="n"></i>Realisasi</span>${kini >= 0 ? h`<span><i class="k"></i>${NAMA_BULAN[kini]} (bulan ini)</span>` : ''}</div>
    <div class="bagan"><div class="bagan-y" aria-hidden="true">${[4, 3, 2, 1, 0].map(k => h`<span style="bottom:${k * 25}%">${ringkas(k * s)}</span>`)}</div>
      <div class="bagan-bidang">${[4, 3, 2, 1].map(k => h`<hr style="bottom:${k * 25}%">`)}
        ${NAMA_BULAN.map((b, i) => h`<div class="bagan-kolom ${i === kini ? 'kini' : ''}" tabindex="0" role="img" aria-label="${b}: target ${rp(target[i])}, realisasi ${rp(nyata[i])}">
          ${target[i] ? h`<i class="t" style="height:${tinggi(target[i])}"></i>` : ''}${nyata[i] ? h`<i class="n" style="height:${tinggi(nyata[i])}"></i>` : ''}
          <span class="bagan-tip" aria-hidden="true"><b>${b}</b><span>Target ${rp(target[i])}</span><span>Realisasi ${rp(nyata[i])}</span></span></div>`)}</div>
      <div class="bagan-x" aria-hidden="true">${NAMA_BULAN.map(b => h`<span>${b.slice(0, 3)}</span>`)}</div></div>
    ${kosong ? h`<p class="hint">${kosong} rekening belum punya target bulanan.</p>` : ''}
    <details class="bagan-tabel"><summary>Lihat sebagai tabel</summary><div class="scroll"><table class="tbl"><thead><tr><th>Bulan</th><th class="r">Target</th><th class="r">Realisasi</th></tr></thead><tbody>${NAMA_BULAN.map((b, i) => h`<tr><td>${b}</td><td class="r">${rp(target[i])}</td><td class="r">${rp(nyata[i])}</td></tr>`)}</tbody></table></div></details>`;
}

export const kartuBagan = (baris, timAda, tahun) => h`<section class="card"><div class="row"><h2 class="grow">Target dan realisasi per bulan</h2><select class="inp saring" data-ubah="bagan-tim" aria-label="Tim pada bagan">${opsi(timAda.map(t => [t.id, t.nama_tim]), '', 'Semua tim')}</select></div><div id="bagan">${isiBagan(baris, tahun)}</div></section>`;
