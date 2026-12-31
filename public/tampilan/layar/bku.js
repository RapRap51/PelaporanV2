import { ambil, kirim, unduh } from '../inti/api.js';
import { h, rp, tgl, chip, opsi, toast, dialog, NAMA_BULAN, $ } from '../inti/ui.js';
import { pilihBerkas } from '../inti/unggah.js';

let bulan = '';
let cari = '';
let cariArsip = '';
const BATAS_ARSIP = 100;

export default async function bku(_, ctx) {
  const [daftar, arsip] = await Promise.all([
    ambil(`draft-bku?tahun=${ctx.tahun}${bulan ? `&bulan=${bulan}` : ''}`),
    ambil(`arsip-bku?tahun=${ctx.tahun}`),
  ]);
  const keuangan = ctx.punya('keuangan');
  const jumlah = s => daftar.filter(t => t.status === s);
  /* Selesai dan Koreksi: hanya yang disebut server untuk akun ini. */
  const tombol = t => t.aksi.filter(a => a === 'selesai' || a === 'koreksi').map(a => h`<button class="btn ghost kecil" data-aksi="${a}" data-id="${t.id}">${a === 'selesai' ? 'Selesai' : 'Koreksi'}</button>`);
  const adaTombol = daftar.some(t => t.aksi.includes('selesai') || t.aksi.includes('koreksi'));
  const penerimaNya = t => t.penerima_nama ?? t.penerima?.nama ?? '-';
  /* Pilihan disimpan di sini agar tidak hilang saat tabel disaring. */
  const pilih = new Set();

  const tampil = () => {
    const q = cari.toLowerCase();
    return daftar.filter(t => !q || `${t.uraian} ${t.kegiatan?.judul ?? ''} ${penerimaNya(t)}`.toLowerCase().includes(q));
  };
  const belum = () => tampil().filter(t => !t.diunduh_at);

  const tabel = () => {
    const L = tampil();
    if (!L.length) return h`<p class="hint">${daftar.length ? 'Tidak ada yang cocok.' : 'Belum ada SPJ di BKU untuk pilihan ini.'}</p>`;
    return h`<div class="scroll"><table class="tbl padat"><thead><tr><th><input type="checkbox" data-ubah="semua" aria-label="Pilih semua yang belum diunduh" ${belum().length && belum().every(t => pilih.has(t.id)) ? 'checked' : ''}></th><th>Tanggal lunas</th><th class="ur">Uraian</th><th class="r">Nominal</th><th>Status</th><th>Unduhan</th>${adaTombol ? h`<th>Tindakan</th>` : ''}</tr></thead><tbody>
      ${L.map(t => h`<tr><td><input type="checkbox" data-ubah="pilih" value="${t.id}" aria-label="Pilih ${t.uraian}" ${pilih.has(t.id) ? 'checked' : ''}></td><td class="nw">${tgl(t.tgl_lunas)}</td><td class="ur"><a href="#/spj-detail/${t.id}">${t.uraian}</a><small>${penerimaNya(t)} • ${t.rekening.kode}</small></td><td class="r">${rp(t.nominal)}</td><td>${chip(t.status)}</td>
        <td>${t.diunduh_at ? h`<span class="chip ${t.berubah ? 'bad' : 'ok'}">${t.berubah ? 'Berubah setelah diunduh' : 'Sudah diunduh'}</span><small>${tgl(t.diunduh_at.slice(0, 10))} • ${t.diunduh_nama ?? '-'}</small>` : h`<span class="hint">Belum</span>`}</td>${adaTombol ? h`<td class="nw">${tombol(t)}</td>` : ''}</tr>`)}
      </tbody></table></div>`;
  };
  const tombolPilihan = () => h`<button class="btn" data-aksi="unduh" ${pilih.size ? '' : 'disabled'}>Unduh Excel (${pilih.size} terpilih)</button>${keuangan && jumlah('draft_bku').length ? h` <button class="btn ghost" data-aksi="kirim">Tandai terkirim</button>` : ''}`;
  const gambarTombol = () => { $('tombolBku').innerHTML = tombolPilihan().s; };
  const gambarTabel = () => { $('tabelBku').innerHTML = tabel().s; gambarTombol(); };

  /* Judul kolom arsip mengikuti berkas lama; dicari tanpa membedakan huruf besar-kecil. */
  const isiArsip = (data, nama) => Object.entries(data).find(([k]) => k.toUpperCase() === nama)?.[1] ?? '';
  const tabelArsip = () => {
    const q = cariArsip.toLowerCase();
    const L = q ? arsip.filter(b => Object.values(b.data).join(' ').toLowerCase().includes(q)) : arsip;
    const uang = v => typeof v === 'number' && v !== 0 ? rp(v) : '';
    return h`<p class="hint">${L.length} baris${L.length > BATAS_ARSIP ? `, ${BATAS_ARSIP} pertama ditampilkan` : ''}.</p>
      <div class="scroll"><table class="tbl"><thead><tr><th>Tanggal</th><th class="ur">Uraian</th><th class="r">Penerimaan</th><th class="r">Tunai</th><th class="r">Transfer</th><th>Penerima</th></tr></thead><tbody>
      ${L.slice(0, BATAS_ARSIP).map(({ data }) => h`<tr><td class="nw">${String(isiArsip(data, 'TANGGAL LUNAS BAYAR'))}</td><td class="ur">${isiArsip(data, 'URAIAN')}</td><td class="r">${uang(isiArsip(data, 'PENERIMAAN'))}</td><td class="r">${uang(isiArsip(data, 'PENGELUARAN TUNAI'))}</td><td class="r">${uang(isiArsip(data, 'PENGELUARAN TRANSFER'))}</td><td>${isiArsip(data, 'PENERIMA')}</td></tr>`)}</tbody></table></div>`;
  };

  const html = h`<div class="ttl"><div class="grow"><h1>BKU</h1><p>Terbentuk dari SPJ yang sudah divalidasi, menurut tanggal lunas.</p></div>
    <div class="menu"><select class="inp" data-ubah="bulan" aria-label="Bulan">${opsi(NAMA_BULAN.map((b, i) => [i + 1, b]), bulan, 'Semua bulan')}</select></div></div>
  <div class="kpi">${[['Draft BKU', 'draft_bku'], ['Terkirim', 'terkirim'], ['Selesai', 'selesai']].map(([l, s]) => h`<div><small>${l}</small><b>${jumlah(s).length}</b><span>${rp(jumlah(s).reduce((a, t) => a + t.nominal, 0))}</span></div>`)}</div>
  <section class="card"><div class="kepT"><h2>Daftar SPJ</h2><input class="inp cari" type="search" data-cari="bku" placeholder="Cari uraian, kegiatan, penerima" aria-label="Cari uraian, kegiatan, atau penerima" value="${cari}"><div id="tombolBku">${tombolPilihan()}</div></div>
    <div id="tabelBku">${tabel()}</div></section>
  <section class="card"><div class="kepT"><h2>Arsip BKU lama ${ctx.tahun}</h2>${ctx.punya('admin') ? h`<button class="btn ghost" data-aksi="arsip">Unggah berkas BKU</button>` : ''}</div>
    ${arsip.length === 0 ? h`<p class="hint">Tidak ada arsip tahun ini. Ganti tahun di kanan atas untuk melihat tahun lain.</p>` : h`<input class="inp" type="search" data-cari="arsip" placeholder="Cari di arsip" aria-label="Cari di arsip" value="${cariArsip}"><div id="arsip">${tabelArsip()}</div>`}</section>`;

  return {
    html,
    siap: wadah => {
      wadah.querySelector('[data-cari=bku]').addEventListener('input', e => { cari = e.target.value; gambarTabel(); });
      wadah.querySelector('[data-cari=arsip]')?.addEventListener('input', e => { cariArsip = e.target.value; $('arsip').innerHTML = tabelArsip().s; });
    },
    ubah: {
      bulan: el => { bulan = el.value; ctx.muat(); },
      pilih: el => {
        el.checked ? pilih.add(Number(el.value)) : pilih.delete(Number(el.value));
        gambarTombol();
      },
      semua: el => {
        belum().forEach(t => el.checked ? pilih.add(t.id) : pilih.delete(t.id));
        if (el.checked && !belum().length) toast('Semua baris sudah pernah diunduh. Centang satu per satu untuk mengunduh ulang.');
        gambarTabel();
      },
    },
    aksi: {
      unduh: async () => {
        const terpilih = daftar.filter(t => pilih.has(t.id));
        const pernah = terpilih.filter(t => t.diunduh_at).length;
        if (pernah && !await dialog('Unduh ulang?', { pesan: `${pernah} dari ${terpilih.length} baris sudah pernah diunduh. Pastikan tidak tercatat dua kali di BKU.`, tombol: 'Unduh ulang' })) return;
        await unduh('draft-bku/unduh', { tahun: ctx.tahun, ids: terpilih.map(t => t.id), ulang: pernah > 0 }, `BKU_${ctx.tahun}.xlsx`);
        toast(`${terpilih.length} baris diunduh.`);
        ctx.muat();
      },
      kirim: async () => {
        const ids = daftar.filter(t => pilih.has(t.id) && t.status === 'draft_bku').map(t => t.id);
        if (!ids.length) return toast('Centang dulu SPJ berstatus Draft BKU yang akan ditandai.');
        if (!await dialog('Tandai terkirim?', { pesan: `${ids.length} SPJ ditandai sudah dikirim.` })) return;
        await kirim('draft-bku/kirim', { ids });
        toast('Ditandai terkirim.');
        ctx.muat();
      },
      selesai: async el => {
        if (!await dialog('Tandai selesai?', { pesan: 'Nominalnya dihitung sebagai Realisasi.' })) return;
        await kirim(`spj/${el.dataset.id}/aksi`, { aksi: 'selesai' });
        toast('Ditandai selesai.');
        ctx.muat();
      },
      koreksi: async el => {
        const isi = await dialog('Koreksi?', { isian: [{ nama: 'catatan', label: 'Catatan', jenis: 'textarea', wajib: true, maks: 1000 }], tombol: 'Koreksi' });
        if (!isi) return;
        await kirim(`spj/${el.dataset.id}/aksi`, { aksi: 'koreksi', catatan: isi.catatan });
        toast('SPJ dikembalikan untuk dikoreksi.');
        ctx.muat();
      },
      arsip: async () => {
        const berkas = await pilihBerkas('.xlsx');
        if (!berkas) return;
        const data = new FormData();
        data.append('berkas', berkas);
        const hasil = await kirim('arsip-bku', data);
        toast(`Arsip ${hasil.tahun}: ${hasil.jumlah} baris tersimpan.`);
        ctx.muat();
      },
    },
  };
}
