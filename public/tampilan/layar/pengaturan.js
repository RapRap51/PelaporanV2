import { ambil, kirim } from '../inti/api.js';
import { h, rp, opsi, toast, dialog } from '../inti/ui.js';

const GRUP = { mamin: 'Makanan dan minuman', perjadin: 'Perjalanan dinas', honor: 'Honorarium', rutin: 'Belanja rutin', jasa: 'Jasa', lain: 'Lain-lain' };
const SYARAT = s => s === '' ? 'selalu' : s === 'ep' ? 'e-purchasing' : s === 'ls' ? 'mekanisme LS' : `jenis ${s.slice(2)}`;
const PEJABAT = [['ppk', 'Pejabat Pembuat Komitmen'], ['bendahara', 'Bendahara'], ['pemberi', 'Pemberi tugas (penanda tangan surat tugas)']];

export default async function pengaturan(_, ctx) {
  const koordinator = ctx.punya('koordinator');
  const admin = ctx.punya('admin');
  const [jenis, checklist, pengguna, kuitansi, tarif] = await Promise.all([
    ambil('jenis'), ambil('checklist'), ambil('pengguna'), ambil('pengaturan/kuitansi'), ambil('pengaturan/perjadin'),
  ]);
  const angka = (nama, label, nilai) => h`<div class="fld"><label for="t_${nama}">${label}</label><input class="inp" id="t_${nama}" name="${nama}" type="number" min="0" step="1" value="${nilai}" required></div>`;
  const kota = tarif.kota.map(k => [k, k]);
  const verifikator = pengguna.filter(u => u.aktif && u.fungsi.includes('keuangan')).map(u => [u.id, u.nama]);
  const mati = koordinator ? '' : 'disabled';

  const bidang = (nama, label, nilai) => h`<div class="fld"><label for="${nama}">${label}</label><input class="inp" id="${nama}" name="${nama}" value="${nilai}" maxlength="160" ${admin ? '' : 'disabled'}></div>`;

  const html = h`<div class="ttl"><div class="grow"><h1>Pengaturan</h1><p>Verifikator, templat uraian, daftar dokumen, dan pejabat kuitansi.</p></div></div>
  <section class="card"><h2>Jenis belanja</h2><p class="hint">${koordinator ? 'Isian templat: {judul} {jenis} {tanggal} {tujuan} {lama} {lama_terbilang}.' : 'Hanya Koordinator yang bisa mengubah.'}</p>
    ${jenis.map(j => h`<form class="per" data-kirim="jenis"><b>${j.nama}</b><input type="hidden" name="id" value="${j.id}">
      <div class="g2"><div class="fld"><label for="v${j.id}">Verifikator</label><select class="inp" id="v${j.id}" name="verifikator_id" ${mati}>${opsi(verifikator, j.verifikator_id, 'Belum ditentukan')}</select></div>
      <div class="fld"><label for="t${j.id}">Templat uraian</label><textarea class="inp" id="t${j.id}" name="templat_uraian" maxlength="300" ${mati}>${j.templat_uraian}</textarea></div></div>
      ${koordinator ? h`<button class="btn kecil">Simpan</button>` : ''}</form>`)}</section>
  <section class="card"><div class="kepT"><h2>Daftar dokumen</h2><button class="btn" data-aksi="tambah">Tambah dokumen</button></div>
    ${Object.entries(GRUP).map(([g, nama]) => h`<details><summary><b>${nama}</b> (${checklist.filter(c => c.grup === g).length})</summary><div class="list">${checklist.filter(c => c.grup === g).map(c => h`<div class="it"><span class="grow"><b>${c.nama}</b><small>Wajib: ${SYARAT(c.syarat)}</small></span><button class="btn ghost kecil" data-aksi="ubah" data-id="${c.id}">Ubah</button><button class="btn ghost kecil" data-aksi="hapus" data-id="${c.id}">Hapus</button></div>`)}</div></details>`)}</section>
  <form class="card" data-kirim="tarif"><h2>Tarif perjalanan dinas</h2><p class="hint">Perjalanan yang sudah disimpan tetap memakai tarif lamanya.</p>
    <div class="per"><b>Harga BBM per liter (Rp)</b><div class="g2">${tarif.bbm.map((b, i) => angka(`bbm_${i}`, b.jenis, b.harga))}</div></div>
    <div class="per"><b>Uang harian (Rp)</b><div class="g2">${angka('harian_luar', 'Luar kota', tarif.harian.luar)}${angka('harian_dalam8', 'Dalam kota > 8 jam', tarif.harian.dalam8)}${angka('harian_dalamLe8', 'Dalam kota s.d. 8 jam', tarif.harian.dalamLe8)}</div></div>
    <div class="per"><b>Standar penginapan per malam (Rp)</b><div class="g2">${['A', 'B', 'C', 'D'].map(t => angka(`hotel_${t}`, `Tingkat ${t}`, tarif.hotel[t]))}${angka('lumpsum_persen', 'Tidak menginap (% standar)', tarif.lumpsum_persen)}${angka('km_per_liter', 'Jarak per liter (km)', tarif.km_per_liter)}</div></div>
    <details><summary><b>Tarif tol sekali jalan</b> (${tarif.tol.length} rute)</summary><p class="hint">${tarif.keterangan_tol}</p>${tarif.tol.map(r => h`<div class="kv"><span>${r.a} – ${r.b}</span><b>${rp(r.tarif)}</b></div>`)}</details>
    <div class="aksi"><button type="button" class="btn ghost" data-aksi="ubah-tol">Ubah tarif tol</button><button type="button" class="btn ghost" data-aksi="ubah-jarak">Ubah jarak</button><button class="btn">Simpan tarif</button></div></form>
  <form class="card" data-kirim="kuitansi"><h2>Pejabat penandatangan kuitansi</h2><p class="hint">${admin ? 'Dicetak pada setiap kuitansi.' : 'Hanya Admin yang bisa mengubah.'}</p>
    <div class="g2">${bidang('unit_nama', 'Nama unit', kuitansi.unit_nama)}${bidang('kedudukan', 'Tempat kedudukan', kuitansi.kedudukan)}</div>
    ${PEJABAT.map(([k, judul]) => h`<div class="per"><b>${judul}</b><div class="g2">${bidang(`${k}.jabatan`, 'Sebutan jabatan', kuitansi[k]?.jabatan)}${bidang(`${k}.nama`, 'Nama', kuitansi[k]?.nama)}${bidang(`${k}.nip`, 'NIP', kuitansi[k]?.nip)}</div></div>`)}
    ${admin ? h`<div class="aksi"><button class="btn">Simpan pejabat</button></div>` : ''}</form>`;

  async function formulirDokumen(c) {
    const hasil = await dialog(c ? 'Ubah dokumen' : 'Tambah dokumen', {
      tombol: 'Simpan',
      isian: [
        { nama: 'grup', label: 'Kelompok', jenis: 'select', opsi: Object.entries(GRUP), nilai: c?.grup },
        { nama: 'nama', label: 'Nama dokumen', nilai: c?.nama, wajib: true },
        { nama: 'kode', label: 'Kode singkat (huruf kecil, angka, garis bawah)', nilai: c?.kode, wajib: true },
        { nama: 'syarat', label: 'Kapan wajib: kosong = selalu, ep = e-purchasing, ls = LS, j:kode = jenis tertentu', nilai: c?.syarat },
      ],
    });
    if (!hasil) return;
    await (c ? kirim(`checklist/${c.id}`, hasil, 'PUT') : kirim('checklist', hasil));
    toast('Tersimpan.');
    ctx.muat();
  }

  const cari = el => checklist.find(c => c.id === Number(el.dataset.id));

  async function ubahRute(judul, label, kunci) {
    const x = await dialog(judul, {
      tombol: 'Simpan',
      isian: [
        { nama: 'a', label: 'Kota pertama', jenis: 'select', opsi: kota, nilai: 'Surabaya' },
        { nama: 'b', label: 'Kota kedua', jenis: 'select', opsi: kota, kosong: 'Pilih…', wajib: true },
        { nama: 'n', label, jenis: 'number', wajib: true },
      ],
    });
    if (!x) return;
    const isi = kunci === 'tol' ? { tol: [{ a: x.a, b: x.b, tarif: Number(x.n) }] } : { jarak: { [`${x.a}|${x.b}`]: Number(x.n), [`${x.b}|${x.a}`]: Number(x.n) } };
    await kirim('pengaturan/perjadin', isi, 'PUT');
    toast('Tersimpan.');
    ctx.muat();
  }

  return {
    html,
    aksi: {
      'ubah-tol': () => ubahRute('Ubah tarif tol', 'Tarif sekali jalan (Rp)', 'tol'),
      'ubah-jarak': () => ubahRute('Ubah jarak', 'Jarak satu arah (km)', 'jarak'),
      tambah: () => formulirDokumen(null),
      ubah: el => formulirDokumen(cari(el)),
      hapus: async el => {
        const c = cari(el);
        if (!await dialog('Hapus dokumen?', { pesan: c.nama, tombol: 'Hapus' })) return;
        await kirim(`checklist/${c.id}`, {}, 'DELETE');
        toast('Dihapus.');
        ctx.muat();
      },
    },
    kirim: {
      jenis: async data => {
        await kirim(`jenis/${data.get('id')}`, { verifikator_id: Number(data.get('verifikator_id')) || null, templat_uraian: data.get('templat_uraian') || null }, 'PUT');
        toast('Tersimpan.');
      },
      tarif: async data => {
        const n = k => Number(data.get(k));
        await kirim('pengaturan/perjadin', {
          bbm: tarif.bbm.map((b, i) => ({ jenis: b.jenis, harga: n(`bbm_${i}`) })),
          harian: { luar: n('harian_luar'), dalam8: n('harian_dalam8'), dalamLe8: n('harian_dalamLe8') },
          hotel: { A: n('hotel_A'), B: n('hotel_B'), C: n('hotel_C'), D: n('hotel_D') },
          lumpsum_persen: n('lumpsum_persen'), km_per_liter: n('km_per_liter'),
        }, 'PUT');
        toast('Tarif tersimpan.');
      },
      kuitansi: async data => {
        const pejabat = k => Object.fromEntries(['jabatan', 'nama', 'nip'].map(x => [x, data.get(`${k}.${x}`) || null]));
        await kirim('pengaturan/kuitansi', { unit_nama: data.get('unit_nama') || null, kedudukan: data.get('kedudukan') || null, ppk: pejabat('ppk'), bendahara: pejabat('bendahara'), pemberi: pejabat('pemberi') }, 'PUT');
        toast('Pejabat tersimpan.');
      },
    },
  };
}
