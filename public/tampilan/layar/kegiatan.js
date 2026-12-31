import { ambil, kirim } from '../inti/api.js';
import { h, rp, tgl, chip, opsi, toast, dialog, $ } from '../inti/ui.js';
import { bukaPopup, pasangTemplat } from '../inti/popup.js';
import { pilihDanUnggah } from '../inti/unggah.js';
import { bukaPerjadinBaru } from './perjadin.js';

const JENIS = { perjadin: 'Perjalanan dinas', rapat: 'Rapat', pengadaan: 'Pengadaan', rutin: 'Rutin' };
const STATUS = { direncanakan: ['Direncanakan', ''], berjalan: ['Berjalan', 'acc'], selesai: ['Selesai', 'ok'] };
const PER_HALAMAN = 10;
let saring = { cari: '', tim: '', pelaksana: '', hal: 1 };

/* Kegiatan terbuka menampilkan estimasinya; yang sudah ditutup (atau tanpa estimasi) menampilkan nilai SPJ-nya. */
const jumlahKegiatan = k => {
  const estimasi = k.estimasi.reduce((s, e) => s + e.estimasi, 0);
  return k.ditutup_at || !estimasi ? k.total_spj : estimasi;
};

export const tombolBaru = () => h`<button class="btn" data-aksi="kegiatan-baru">+ Kegiatan</button><button class="btn ghost" data-aksi="perjadin-baru">+ Perjalanan Dinas</button>`;
export const aksiBaru = ctx => ({ 'kegiatan-baru': () => bukaKegiatanBaru(ctx), 'perjadin-baru': () => bukaPerjadinBaru(ctx) });

async function bukaKegiatanBaru(ctx) {
  const [tim, dasbor] = await Promise.all([ambil('tim'), ambil(`dasbor?tahun=${ctx.tahun}`)]);
  const rekening = dasbor.rekening.map(r => [r.id, `${r.nama} (${tim.find(t => t.id === r.tim_id)?.nama_tim}) — sisa ${rp(r.sisa_tersedia)}`]);
  const pilihTim = ctx.punya('koordinator') || !ctx.saya.tim_id;
  let dasar = null;

  /* Perjalanan dinas punya alurnya sendiri. */
  const jenis = Object.entries(JENIS).filter(([k]) => k !== 'perjadin');
  const baris = () => h`<div class="baris-isi"><select class="inp" name="rekening" aria-label="Rekening" required>${opsi(rekening, '', 'Pilih rekening…')}</select><input class="inp" name="jumlah" type="number" min="1" step="1" inputmode="numeric" placeholder="Estimasi (Rp)" aria-label="Estimasi dalam rupiah" required><button type="button" class="btn ghost" data-p="hapus-baris" aria-label="Hapus baris">×</button></div>`;

  const isi = data => ({
    judul: data.get('judul'), jenis: data.get('jenis'), tgl_mulai: data.get('tgl_mulai'),
    tgl_selesai: data.get('tgl_selesai') || data.get('tgl_mulai'),
    tim_id: data.get('tim_id') ? Number(data.get('tim_id')) : null,
    mendesak: data.has('mendesak'), alasan: data.get('alasan') || null, dasar_berkas_id: dasar,
    estimasi: data.getAll('rekening').map((r, i) => [Number(r), Number(data.getAll('jumlah')[i])]),
  });

  bukaPopup({
    judul: 'Daftarkan Kegiatan',
    keterangan: `Anggaran ${ctx.tahun}. Daftarkan sebelum dilaksanakan.`,
    langkah: [
      {
        nama: 'Kegiatan',
        isi: h`<div class="fld"><label for="jenis">Jenis</label><select class="inp" id="jenis" name="jenis">${opsi(jenis, 'rapat')}</select></div>
          <div class="fld"><label for="judul">Nama kegiatan</label><input class="inp" id="judul" name="judul" maxlength="255" required></div>
          <div class="g2"><div class="fld"><label for="mulai">Tanggal mulai</label><input class="inp" id="mulai" name="tgl_mulai" type="date" required></div>
            <div class="fld"><label for="selesai">Tanggal selesai</label><input class="inp" id="selesai" name="tgl_selesai" type="date"></div></div>
          ${pilihTim ? h`<div class="fld"><label for="tim">Tim pelaksana</label><select class="inp" id="tim" name="tim_id" required>${opsi(tim.map(t => [t.id, t.nama_tim]), ctx.saya.tim_id, 'Pilih…')}</select></div>` : ''}
          <label class="cek fld"><input type="checkbox" name="mendesak"><span><b>Kegiatan mendesak</b><small>Didaftarkan setelah dilaksanakan, paling lambat 3 hari kerja sesudah selesai.</small></span></label>
          <div id="mendesak" hidden><div class="fld"><label for="alasan">Alasan mendesak</label><textarea class="inp" id="alasan" name="alasan" maxlength="1000" required></textarea></div>
            <div class="fld"><button type="button" class="btn ghost" data-p="unggah-dasar">Unggah dasar pelaksanaan</button> <span class="hint" id="namaDasar">Undangan, disposisi, atau nota dinas.</span></div></div>`,
      },
      { nama: 'Estimasi biaya', isi: h`<div id="estimasi">${baris()}</div><button type="button" class="btn ghost kecil" data-p="tambah-baris">+ Baris estimasi</button>` },
    ],
    ringkasan: form => {
      const d = isi(new FormData(form));
      return h`<div class="kv"><span>Nama kegiatan</span><b>${d.judul}</b></div><div class="kv"><span>Jenis</span><b>${JENIS[d.jenis]}</b></div>
        <div class="kv"><span>Tanggal</span><b>${tgl(d.tgl_mulai)}${d.tgl_selesai !== d.tgl_mulai ? ` s.d. ${tgl(d.tgl_selesai)}` : ''}</b></div>
        ${d.mendesak ? h`<div class="kv"><span>Mendesak</span><b>${d.alasan}</b></div>` : ''}
        ${d.estimasi.map(([id, n]) => h`<div class="kv"><span>${rekening.find(r => r[0] === id)?.[1]}</span><b>${rp(n)}</b></div>`)}
        <div class="kv tot"><span>Total estimasi</span><b>${rp(d.estimasi.reduce((s, e) => s + e[1], 0))}</b></div>`;
    },
    siap: form => {
      const isiTemplat = pasangTemplat(form.elements.namedItem('judul'));
      const pilihan = form.elements.namedItem('jenis');
      isiTemplat(pilihan.value);
      pilihan.addEventListener('change', () => isiTemplat(pilihan.value));
      form.elements.namedItem('mendesak').addEventListener('change', e => { $('mendesak').hidden = !e.target.checked; });
    },
    klik: async el => {
      if (el.dataset.p === 'tambah-baris') $('estimasi').insertAdjacentHTML('beforeend', baris().s);
      if (el.dataset.p === 'hapus-baris' && $('estimasi').children.length > 1) el.closest('.baris-isi').remove();
      if (el.dataset.p === 'unggah-dasar') {
        try {
          const hasil = await pilihDanUnggah();
          if (hasil) { dasar = hasil.id; $('namaDasar').textContent = 'Terunggah: ' + hasil.nama; }
        } catch (e) { toast(e.message); }
      }
    },
    simpan: async data => {
      const k = await kirim('kegiatan', isi(data));
      toast('Kegiatan tersimpan.');
      ctx.buka('kegiatan-detail', k.id);
    },
  });
}

/* Menu ⋯ mengambang di luar tabel agar tidak terpotong; ditutup oleh ketukan atau gulir berikutnya. */
const tutupApung = () => { const a = $('apung'); if (a) a.hidden = true; };
document.addEventListener('click', e => { if (!e.target.closest('[data-aksi=menu]')) tutupApung(); });
addEventListener('scroll', tutupApung, true);

/* Judul yang sama di semua sub menu Beranda. */
export const judulBeranda = ctx => h`<div class="ttl"><div class="grow"><h1>Halo, ${ctx.saya.nama}</h1><p>Tahun anggaran ${ctx.tahun}</p></div><div class="menu">${tombolBaru()}</div></div>`;

export async function daftarKegiatan(_, ctx) {
  const [daftar, tim] = await Promise.all([ambil(`kegiatan?tahun=${ctx.tahun}`), ambil('tim')]);
  const namaTim = id => tim.find(t => t.id === id)?.nama_tim ?? '-';
  const urut = daftar.slice().reverse();
  const pelaksana = [...new Map(daftar.map(k => [k.pembuat.id, k.pembuat.nama])).entries()].sort((a, b) => a[1].localeCompare(b[1]));
  if (!pelaksana.some(p => String(p[0]) === saring.pelaksana)) saring.pelaksana = '';

  const isi = () => {
    const q = saring.cari.toLowerCase();
    const L = urut.filter(k => (!saring.tim || String(k.tim_id) === saring.tim) && (!saring.pelaksana || String(k.pembuat.id) === saring.pelaksana)
      && (!q || k.judul.toLowerCase().includes(q)));
    const jumlahHal = Math.max(1, Math.ceil(L.length / PER_HALAMAN));
    saring.hal = Math.min(saring.hal, jumlahHal);
    const awal = (saring.hal - 1) * PER_HALAMAN;
    if (!L.length) return h`<p class="hint">${daftar.length ? 'Tidak ada yang cocok.' : `Belum ada kegiatan tahun ${ctx.tahun}.`}</p>`;

    return h`<div class="scroll bing"><table class="tbl padat"><thead><tr><th class="ur">Kegiatan</th><th>Pelaksana / Tim</th><th>Kategori</th><th>Tanggal</th><th>Status</th><th class="r">Jumlah</th><th aria-label="Aksi"></th></tr></thead><tbody>
      ${L.slice(awal, awal + PER_HALAMAN).map(k => h`<tr><td class="ur"><a href="#/kegiatan-detail/${k.id}">${k.judul}</a>${k.mendesak ? h` <span class="chip bad">Mendesak</span>` : ''}</td>
        <td><span class="orang"><span class="av w${k.pembuat.id % 5 + 1}">${k.pembuat.nama.slice(0, 2).toUpperCase()}</span><span>${k.pembuat.nama}<small>${namaTim(k.tim_id)}</small></span></span></td>
        <td>${JENIS[k.jenis]}</td><td class="nw">${tgl(k.tgl_mulai)}</td><td><span class="chip ${STATUS[k.status][1]}">${STATUS[k.status][0]}</span></td>
        <td class="r">${rp(jumlahKegiatan(k))}</td>
        <td><button type="button" class="titik" data-aksi="menu" data-id="${k.id}" aria-label="Aksi untuk ${k.judul}">⋯</button></td></tr>`)}</tbody></table></div>
      <div class="hal"><span>Menampilkan ${awal + 1}–${Math.min(awal + PER_HALAMAN, L.length)} dari ${L.length}</span>
        ${jumlahHal > 1 ? h`<div><button type="button" data-aksi="hal" data-hal="${saring.hal - 1}" ${saring.hal === 1 ? 'disabled' : ''}>‹ Sebelumnya</button>
          ${Array.from({ length: jumlahHal }, (_, i) => h`<button type="button" data-aksi="hal" data-hal="${i + 1}" class="${i + 1 === saring.hal ? 'on' : ''}">${i + 1}</button>`)}
          <button type="button" data-aksi="hal" data-hal="${saring.hal + 1}" ${saring.hal === jumlahHal ? 'disabled' : ''}>Berikutnya ›</button></div>` : ''}</div>`;
  };
  const gambar = () => { $('tabel').innerHTML = isi().s; };

  const html = h`${judulBeranda(ctx)}
  <section class="card"><div class="kepT"><h2>Daftar kegiatan</h2><input class="inp cari" type="search" data-cari placeholder="Cari kegiatan" aria-label="Cari kegiatan" value="${saring.cari}">
    <select class="inp" data-ubah="tim" aria-label="Tim">${opsi(tim.map(t => [t.id, t.nama_tim]), saring.tim, 'Semua tim')}</select>
    <select class="inp" data-ubah="pelaksana" aria-label="Pelaksana">${opsi(pelaksana, saring.pelaksana, 'Semua pelaksana')}</select></div>
    <div id="tabel">${isi()}</div></section><div id="apung" hidden></div>`;

  return {
    html,
    siap: wadah => wadah.querySelector('[data-cari]').addEventListener('input', e => { saring.cari = e.target.value; saring.hal = 1; gambar(); }),
    ubah: {
      tim: el => { saring.tim = el.value; saring.hal = 1; gambar(); },
      pelaksana: el => { saring.pelaksana = el.value; saring.hal = 1; gambar(); },
    },
    aksi: {
      ...aksiBaru(ctx),
      hal: el => { saring.hal = Number(el.dataset.hal); gambar(); },
      menu: el => {
        const k = daftar.find(x => x.id === Number(el.dataset.id));
        const a = $('apung');
        a.innerHTML = h`<a href="#/kegiatan-detail/${k.id}">Buka</a>${k.status === 'selesai' ? '' : h`<a href="#/spj-baru/${k.id}">Buat SPJ</a>`}${k.bisa_tutup ? h`<button type="button" data-aksi="tutup" data-id="${k.id}">Tutup kegiatan</button>` : ''}`.s;
        a.hidden = false;
        const r = el.getBoundingClientRect();
        a.style.left = `${Math.max(8, r.right - a.offsetWidth)}px`;
        a.style.top = `${r.bottom + a.offsetHeight + 8 > innerHeight ? r.top - a.offsetHeight - 4 : r.bottom + 4}px`;
      },
      tutup: async el => {
        if (!await dialog('Tutup kegiatan?', { pesan: 'Sisa rencana anggarannya dilepas, dan SPJ baru tidak bisa dibuat lagi.' })) return;
        await kirim(`kegiatan/${el.dataset.id}/tutup`);
        toast('Kegiatan ditutup.');
        ctx.muat();
      },
    },
  };
}

export async function kegiatanDetail(id, ctx) {
  const k = await ambil(`kegiatan/${id}`);
  const [spj, rekening, tim, perjalanan] = await Promise.all([ambil(`spj?kegiatan=${k.id}`), ambil(`rekening?tahun=${k.tahun}`), ambil('tim'), k.jenis === 'perjadin' ? ambil(`perjadin?kegiatan=${k.id}`) : []]);

  const html = h`<div class="ttl"><div class="grow"><h1 class="${k.judul.length > 70 ? 'panjang' : ''}">${k.judul}</h1><p>${JENIS[k.jenis]} • ${tgl(k.tgl_mulai)}${k.tgl_selesai !== k.tgl_mulai ? h` s.d. ${tgl(k.tgl_selesai)}` : ''} • ${tim.find(t => t.id === k.tim_id)?.nama_tim}</p></div>
    <div class="menu">${k.ditutup_at ? h`<span class="chip">Ditutup</span>` : h`<a class="btn" href="#/spj-baru/${k.id}">Buat SPJ</a>`}${k.bisa_tutup ? h`<button class="btn ghost" data-aksi="tutup">Tutup kegiatan</button>` : ''}</div></div>
  ${k.mendesak ? h`<div class="alert warn"><b>Mendesak.</b> ${k.alasan} <a class="btn ghost kecil" href="/api/berkas/${k.dasar_berkas_id}" target="_blank" rel="noopener">Dasar pelaksanaan</a></div>` : ''}
  <section class="card"><h2>Estimasi</h2>${k.estimasi.length ? k.estimasi.map(e => h`<div class="kv"><span>${rekening.find(r => r.id === e.rekening_id)?.nama}</span><b>${rp(e.estimasi)}</b></div>`) : h`<p class="hint">Tidak ada estimasi untuk kegiatan ini. Nilainya terlihat pada daftar SPJ di bawah.</p>`}</section>
  ${k.jenis === 'perjadin' ? h`<section class="card"><div class="kepT"><h2>Perjalanan dinas</h2>${k.ditutup_at ? '' : h`<a class="btn" href="#/perjadin-baru/${k.id}">Rencana perjalanan</a>`}</div><div class="list">${perjalanan.length === 0 ? h`<p class="hint">Belum ada. Isi rencana perjalanan agar biaya, SPJ, dan dokumennya terbentuk sendiri.</p>` : perjalanan.map(x => h`<a class="it" href="#/perjadin/${x.id}"><span class="grow"><b>${x.tujuan}</b><small>${tgl(x.tgl_berangkat)} s.d. ${tgl(x.tgl_kembali)} • ${x.jumlah_peserta} peserta • ${rp(x.total)}</small></span></a>`)}</div></section>` : ''}
  <section class="card"><h2>SPJ kegiatan ini</h2><div class="list">${spj.length === 0 ? h`<p class="hint">Belum ada.</p>` : spj.map(t => h`<a class="it" href="#/spj-detail/${t.id}"><span class="grow"><b>${t.uraian}</b><small>${t.pemilik.nama} • ${rp(t.nominal)}</small></span>${chip(t.status)}</a>`)}</div></section>`;

  return {
    html,
    aksi: {
      tutup: async () => {
        if (!await dialog('Tutup kegiatan?', { pesan: 'Sisa rencana anggarannya dilepas, dan SPJ baru tidak bisa dibuat lagi.' })) return;
        await kirim(`kegiatan/${k.id}/tutup`);
        toast('Kegiatan ditutup.');
        ctx.muat();
      },
    },
  };
}
