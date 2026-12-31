/* Target Anggaran: jadwal penyerapan per bulan, dan capaiannya. */
import { ambil, kirim } from '../inti/api.js';
import { h, rp, opsi, toast, berkasIsian, $, NAMA_BULAN } from '../inti/ui.js';

const jumlah = a => a.reduce((s, v) => s + v, 0);
const angka = n => n.toLocaleString('id-ID');
const persen = (a, b) => (b ? (a / b * 100).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '%' : '-');

async function muatData(ctx) {
  const [rekening, tim] = await Promise.all([ambil(`rak?tahun=${ctx.tahun}`), ambil('tim')]);
  const namaTim = id => tim.find(t => t.id === id)?.nama_tim ?? '-';
  const timAda = [...new Set(rekening.map(r => r.tim_id))].map(id => [String(id), namaTim(id)]);
  return { rekening, namaTim, timAda };
}
const pilihTim = (timAda, kini) => h`<select class="inp saring" data-ubah="tim" aria-label="Tim">${opsi(timAda, kini, 'Semua tim')}</select>`;
const namaRekening = (r, namaTim) => h`<td>${r.nama}<small>${r.kode} • ${namaTim(r.tim_id)}</small></td>`;

export default async function rencana(_, ctx) {
  const { rekening, namaTim, timAda } = await muatData(ctx);
  const boleh = ctx.punya('admin', 'koordinator');
  let tim = '', dataImpor = null;

  const keadaan = r => (!r.bulan ? h`<span class="chip">Belum diisi</span>`
    : jumlah(r.bulan) === r.pagu ? h`<span class="chip ok">Sesuai pagu</span>`
      : h`<span class="chip bad">Selisih ${rp(r.pagu - jumlah(r.bulan))}</span>`);
  const tabel = () => h`<div class="scroll"><table class="tbl padat"><thead><tr><th>Rekening</th><th class="r">Pagu</th>${NAMA_BULAN.map(b => h`<th class="r">${b.slice(0, 3)}</th>`)}<th>Keadaan</th>${boleh ? h`<th></th>` : ''}</tr></thead>
    <tbody>${rekening.filter(r => !tim || String(r.tim_id) === tim).map(r => h`<tr>${namaRekening(r, namaTim)}<td class="r">${angka(r.pagu)}</td>${NAMA_BULAN.map((_, i) => h`<td class="r">${r.bulan ? angka(r.bulan[i]) : '-'}</td>`)}<td>${keadaan(r)}</td>${boleh ? h`<td><button type="button" class="btn ghost kecil" data-aksi="isi" data-id="${r.id}">Isi</button></td>` : ''}</tr>`)}</tbody></table></div>`;

  const html = h`<div class="ttl"><div class="grow"><h1>Jadwal Bulanan</h1><p>Tahun ${ctx.tahun} • target penyerapan per bulan.</p></div>
    ${boleh ? h`<div class="menu"><a class="btn ghost" href="/api/rak/template?tahun=${ctx.tahun}">Unduh template</a></div>` : ''}</div>
  ${boleh ? h`<form class="card" data-kirim="pratinjau"><h2>Unggah sekaligus</h2><p class="hint">Isi template per bulan, lalu unggah. Jumlah 12 bulan tiap rekening harus sama dengan pagu.</p>
    <div class="fld"><label for="rk">Berkas template target</label>${berkasIsian('rk', 'berkas', '.xlsx')}</div><button class="btn">Pratinjau</button><div id="pratinjau"></div></form>` : ''}
  <div id="isian"></div>
  <section class="card"><div class="row"><h2 class="grow">Jadwal per rekening</h2>${pilihTim(timAda, tim)}</div><div id="tabel">${rekening.length ? tabel() : h`<p class="hint">Belum ada pagu tahun ini.</p>`}</div></section>`;

  const hitung = form => {
    const r = rekening.find(x => x.id === Number(form.dataset.id));
    const sisa = r.pagu - jumlah([...form.querySelectorAll('[data-ubah=bulan]')].map(i => Number(i.value) || 0));
    form.querySelector('#sisa').textContent = sisa === 0 ? 'Sudah sama dengan pagu.' : sisa > 0 ? `Belum terbagi ${rp(sisa)}.` : `Kelebihan ${rp(-sisa)}.`;
  };

  return {
    html,
    ubah: {
      tim: el => { tim = el.value; $('tabel').innerHTML = tabel().s; },
      bulan: el => hitung(el.form),
    },
    aksi: {
      isi: el => {
        const r = rekening.find(x => x.id === Number(el.dataset.id));
        $('isian').innerHTML = h`<form class="card" data-kirim="simpan" data-id="${r.id}"><h2>${r.nama}</h2><p class="hint">${r.kode} • ${namaTim(r.tim_id)} • pagu ${rp(r.pagu)}</p>
          <div class="bulan12">${NAMA_BULAN.map((b, i) => h`<div class="fld"><label for="b${i}">${b}</label><input class="inp" id="b${i}" name="b${i}" type="number" min="0" step="1" inputmode="numeric" data-ubah="bulan" value="${r.bulan?.[i] ?? 0}" required></div>`)}</div>
          <p class="hint" id="sisa" aria-live="polite"></p><div class="aksi"><button type="button" class="btn ghost" data-aksi="batal">Batal</button><button class="btn">Simpan</button></div></form>`.s;
        const form = $('isian').firstElementChild;
        hitung(form);
        form.scrollIntoView({ block: 'start', behavior: 'smooth' });
        form.querySelector('input').focus({ preventScroll: true });
      },
      batal: () => { $('isian').innerHTML = ''; },
      'simpan-impor': async () => {
        dataImpor.delete('pratinjau');
        await kirim('rak/impor', dataImpor);
        toast('Target tersimpan.');
        ctx.muat();
      },
    },
    kirim: {
      simpan: async (data, form) => {
        await kirim(`rak/${form.dataset.id}`, { bulan: NAMA_BULAN.map((_, i) => Number(data.get('b' + i))) }, 'PUT');
        toast('Target tersimpan.');
        ctx.muat();
      },
      pratinjau: async data => {
        data.append('tahun', ctx.tahun);
        data.append('pratinjau', '1');
        const hasil = await kirim('rak/impor', data);
        dataImpor = data;
        const salah = hasil.filter(b => b.status === 'salah').length;
        const berubah = hasil.some(b => ['baru', 'berubah'].includes(b.status));
        $('pratinjau').innerHTML = h`<div class="alert ${salah ? 'bad' : 'info'}">${hasil.length - salah} baris benar.${salah ? ` ${salah} baris salah. Perbaiki berkasnya; tidak ada yang bisa disimpan.` : ''}</div>
          <div class="scroll"><table class="tbl"><thead><tr><th>Rekening</th><th>Status</th><th class="r">Pagu</th><th class="r">Jumlah 12 bulan</th><th>Keterangan</th></tr></thead><tbody>${hasil.map(b => h`<tr><td>${b.nama}<small>${b.kode} • baris ${b.baris}</small></td><td>${b.status}</td><td class="r">${b.pagu === null ? '-' : rp(b.pagu)}</td><td class="r">${b.jumlah === null ? '-' : rp(b.jumlah)}</td><td>${b.pesan}</td></tr>`)}</tbody></table></div>
          ${salah || !berubah ? '' : h`<div class="aksi"><button type="button" class="btn" data-aksi="simpan-impor">Simpan target</button></div>`}`.s;
      },
    },
  };
}

/* Periode: [bulan awal, bulan akhir] mulai 0. */
const PERIODE = {
  bulan: NAMA_BULAN.map((b, i) => [b.slice(0, 3), i, i]),
  tw: [['Triwulan I', 0, 2], ['Triwulan II', 3, 5], ['Triwulan III', 6, 8], ['Triwulan IV', 9, 11]],
  semester: [['Semester I', 0, 5], ['Semester II', 6, 11]],
};

export async function sinkron(_, ctx) {
  const { rekening, namaTim, timAda } = await muatData(ctx);
  const sekarang = new Date().getFullYear() === ctx.tahun ? new Date().getMonth() : 0;
  let jenis = 'semester', ke = sekarang < 6 ? 0 : 1, tim = '';

  /* Angka satu rekening pada periode terpilih. Semester II mendapat sisa semester I. */
  const hitung = r => {
    const [, a, z] = PERIODE[jenis][ke];
    const potong = x => jumlah(x.slice(a, z + 1));
    const rak = r.bulan ? potong(r.bulan) : 0;
    const bawa = r.bulan && jenis === 'semester' && ke === 1
      ? Math.max(0, jumlah(r.bulan.slice(0, 6)) - jumlah(r.realisasi.slice(0, 6)) - jumlah(r.proses.slice(0, 6))) : 0;
    return { isi: !!r.bulan, rak, bawa, realisasi: potong(r.realisasi), proses: potong(r.proses) };
  };
  const status = x => {
    if (!x.isi) return h`<span class="chip">Target belum diisi</span>`;
    if (x.realisasi + x.proses <= x.rak + x.bawa) return h`<span class="chip ok">${jenis === 'semester' ? 'Dalam batas' : 'Sesuai target'}</span>`;
    return jenis === 'semester' ? h`<span class="chip bad">Melampaui</span>` : h`<span class="chip warn">Di atas target</span>`;
  };
  const sel = x => h`<td class="r">${x.isi ? angka(x.rak) : '-'}${x.bawa ? h`<small>+ terbawa ${angka(x.bawa)}</small>` : ''}</td><td class="r">${angka(x.realisasi)}</td><td class="r">${angka(x.proses)}</td><td class="r">${persen(x.realisasi, x.rak)}</td><td class="r">${x.isi ? angka(x.rak + x.bawa - x.realisasi - x.proses) : '-'}</td><td>${status(x)}</td>`;

  const isi = () => {
    const baris = rekening.filter(r => !tim || String(r.tim_id) === tim).map(r => [r, hitung(r)]);
    /* Baris jumlah hanya menghitung rekening yang targetnya sudah diisi. */
    const total = baris.map(b => b[1]).filter(x => x.isi).reduce((t, x) => ({ isi: true, rak: t.rak + x.rak, bawa: t.bawa + x.bawa, realisasi: t.realisasi + x.realisasi, proses: t.proses + x.proses }), { isi: false, rak: 0, bawa: 0, realisasi: 0, proses: 0 });
    const lewat = baris.filter(([, x]) => x.isi && x.realisasi + x.proses > x.rak + x.bawa).length;
    return h`<div class="tahap ${jenis === 'bulan' ? 'bln' : ''}">${PERIODE[jenis].map(([n], i) => h`<button type="button" data-aksi="ke" data-id="${i}" class="${i === ke ? 'on' : ''}" aria-pressed="${i === ke}">${n}</button>`)}</div>
      ${lewat ? h`<div class="alert ${jenis === 'semester' ? 'bad' : 'warn'}">${lewat} rekening ${jenis === 'semester' ? 'melampaui batas semester' : 'di atas target periode ini'}.</div>` : ''}
      <div class="scroll"><table class="tbl padat"><thead><tr><th>Rekening</th><th class="r">Target</th><th class="r">Realisasi</th><th class="r">Dalam proses</th><th class="r">% realisasi</th><th class="r">Sisa target</th><th>Status</th></tr></thead>
      <tbody>${baris.map(([r, x]) => h`<tr>${namaRekening(r, namaTim)}${sel(x)}</tr>`)}${total.isi ? h`<tr class="jml"><td>Jumlah (yang sudah diisi)</td>${sel(total)}</tr>` : ''}</tbody></table></div>`;
  };

  const html = h`<div class="ttl"><div class="grow"><h1>Capaian</h1><p>Tahun ${ctx.tahun} • penyerapan dibandingkan dengan target, menurut tanggal lunas SPJ.</p></div>
    ${rekening.length ? h`<div class="menu"><a class="btn ghost" id="unduh" href="/api/rak/capaian?tahun=${ctx.tahun}">Unduh capaian (Excel)</a></div>` : ''}</div>
  <section class="card"><div class="row lipat"><div class="tahap grow">${[['bulan', 'Bulan'], ['tw', 'Triwulan'], ['semester', 'Semester']].map(([k, n]) => h`<button type="button" data-aksi="jenis" data-id="${k}" class="${k === jenis ? 'on' : ''}" aria-pressed="${k === jenis}">${n}</button>`)}</div>${pilihTim(timAda, tim)}</div>
    <p class="hint">Bulan dan triwulan adalah target. Batas yang tidak boleh dilampaui dihitung per semester.</p>
    <div id="sinkron">${rekening.length ? isi() : h`<p class="hint">Belum ada pagu tahun ini.</p>`}</div></section>`;

  const gambar = () => { if (rekening.length) $('sinkron').innerHTML = isi().s; };
  return {
    html,
    ubah: {
      tim: el => {
        tim = el.value;
        /* Unduhan mengikuti saringan tim yang sedang dipilih. */
        if ($('unduh')) $('unduh').href = `/api/rak/capaian?tahun=${ctx.tahun}${tim ? `&tim_id=${tim}` : ''}`;
        gambar();
      },
    },
    aksi: {
      jenis: el => {
        jenis = el.dataset.id;
        ke = jenis === 'bulan' ? sekarang : jenis === 'tw' ? Math.floor(sekarang / 3) : sekarang < 6 ? 0 : 1;
        el.parentElement.querySelectorAll('button').forEach(b => { b.classList.toggle('on', b === el); b.setAttribute('aria-pressed', b === el); });
        gambar();
      },
      ke: el => { ke = Number(el.dataset.id); gambar(); },
    },
  };
}
