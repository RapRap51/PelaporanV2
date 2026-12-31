import { ambil, kirim } from '../inti/api.js';
import { h, rp, tgl, opsi, toast, dialog, berkasIsian, $ } from '../inti/ui.js';

export default async function anggaran(_, ctx) {
  const [rekening, tim] = await Promise.all([ambil(`rekening?tahun=${ctx.tahun}`), ambil('tim')]);
  const namaTim = id => tim.find(t => t.id === id)?.nama_tim ?? '-';
  let dataImpor = null;

  const html = h`<div class="ttl"><div class="grow"><h1>Anggaran</h1><p>Tahun ${ctx.tahun} • total pagu ${rp(rekening.reduce((s, r) => s + r.pagu, 0))}</p></div>
    <div class="menu"><a class="btn ghost" href="/api/anggaran/template?tahun=${ctx.tahun}">Unduh template</a><button class="btn" data-aksi="tambah">+ Rekening</button></div></div>
  <form class="card" data-kirim="pratinjau"><h2>Impor dari SIPD</h2><p class="hint">Unggah rekap belanja .xlsx dari SIPD apa adanya. Baris rinci dijumlahkan per rekening.</p><div class="g2">
    <div class="fld"><label for="bk">Berkas rekap SIPD</label>${berkasIsian('bk', 'berkas', '.xlsx')}</div>
    <div class="fld"><label for="jn">Jenis</label><select class="inp" id="jn" name="jenis">${opsi([['murni', 'APBD murni'], ['perubahan', 'Perubahan']], rekening.length ? 'perubahan' : 'murni')}</select></div>
    <div class="fld"><label for="ds">Dasar (nomor DPA atau surat)</label><input class="inp" id="ds" name="dasar" maxlength="255" required></div></div>
    <button class="btn">Pratinjau</button><div id="pratinjau"></div></form>
  <section class="card"><h2>Rekening</h2><div class="list">${rekening.length === 0 ? h`<p class="hint">Belum ada pagu tahun ini.</p>` : rekening.map(r => h`<div class="it"><span class="grow"><b>${r.nama}</b><small>${r.kode} • ${namaTim(r.tim_id)}${r.pagu !== r.pagu_murni ? ` • pagu murni ${rp(r.pagu_murni)}` : ''}</small></span><b>${rp(r.pagu)}</b><button class="btn ghost kecil" data-aksi="ubah" data-id="${r.id}">Ubah</button><button class="btn ghost kecil" data-aksi="riwayat" data-id="${r.id}">Riwayat</button></div>`)}</div></section>`;

  const cari = el => rekening.find(r => r.id === Number(el.dataset.id));
  const selesai = hasil => { toast(hasil.peringatan ?? 'Tersimpan.'); ctx.muat(); };

  return {
    html,
    kirim: {
      pratinjau: async data => {
        data.append('tahun', ctx.tahun);
        data.append('pratinjau', '1');
        const hasil = await kirim('anggaran/impor', data);
        dataImpor = data;
        const salah = hasil.filter(b => b.status === 'salah').length;
        const isi = hasil.filter(b => b.status !== 'tidak_di_berkas');
        const hilang = hasil.length - isi.length;
        const total = isi.reduce((s, b) => s + (b.status === 'salah' ? 0 : b.pagu_baru), 0);
        const tidakBerubah = isi.every(b => b.status === 'tetap');
        $('pratinjau').innerHTML = h`<div class="alert ${salah ? 'bad' : 'info'}">${isi.length - salah} rekening: ${['baru', 'berubah', 'tetap'].map(s => `${isi.filter(b => b.status === s).length} ${s}`).join(', ')}.${salah ? ` ${salah} baris salah. Perbaiki berkasnya; tidak ada yang bisa disimpan.` : ''}${hilang ? ` ${hilang} rekening di sistem tidak ada di berkas dan tidak diubah.` : ''}</div>
          <div class="grand"><span>Total Harga di berkas</span><b>${rp(total)}</b></div>
          <div class="scroll"><table class="tbl"><thead><tr><th>Rekening</th><th>Status</th><th class="r">Pagu lama</th><th class="r">Total Harga</th><th>Keterangan</th></tr></thead><tbody>${hasil.map(b => h`<tr><td>${b.nama}<small>${b.kode}${b.status === 'salah' ? ` • baris ${b.baris}` : ''}</small></td><td>${b.status === 'tidak_di_berkas' ? 'tidak ada di berkas' : b.status}</td><td class="r">${b.pagu_lama === null ? '-' : rp(b.pagu_lama)}</td><td class="r">${b.pagu_baru === null ? '-' : rp(b.pagu_baru)}</td><td>${b.pesan}</td></tr>`)}</tbody></table></div>
          ${salah || tidakBerubah ? '' : h`<div class="aksi"><button type="button" class="btn" data-aksi="simpan-impor">Simpan perubahan</button></div>`}`.s;
      },
    },
    aksi: {
      'simpan-impor': async () => {
        dataImpor.delete('pratinjau');
        await kirim('anggaran/impor', dataImpor);
        toast('Anggaran tersimpan.');
        ctx.muat();
      },
      tambah: async () => {
        const hasil = await dialog('Tambah rekening', {
          tombol: 'Simpan',
          isian: [
            { nama: 'tim_id', label: 'Sub kegiatan', jenis: 'select', opsi: tim.map(t => [t.id, `${t.nama_sub} (${t.nama_tim})`]) },
            { nama: 'kode_rka', label: 'Kode rekening', wajib: true },
            { nama: 'nama', label: 'Nama rekening', wajib: true },
            { nama: 'pagu', label: 'Pagu (Rp)', jenis: 'number', wajib: true },
            { nama: 'dasar', label: 'Dasar', wajib: true },
          ],
        });
        if (!hasil) return;
        selesai(await kirim('rekening', { ...hasil, tim_id: Number(hasil.tim_id), pagu: Number(hasil.pagu), tahun: ctx.tahun }));
      },
      ubah: async el => {
        const r = cari(el);
        const hasil = await dialog(r.nama, { tombol: 'Simpan', isian: [{ nama: 'pagu', label: 'Pagu baru (Rp)', jenis: 'number', nilai: r.pagu, wajib: true }, { nama: 'dasar', label: 'Dasar perubahan', wajib: true }] });
        if (!hasil) return;
        selesai(await kirim(`rekening/${r.id}`, { pagu: Number(hasil.pagu), dasar: hasil.dasar }, 'PUT'));
      },
      riwayat: async el => {
        const r = cari(el);
        const L = await ambil(`rekening/${r.id}/riwayat`);
        await dialog(`Riwayat pagu: ${r.nama}`, { pesan: L.length ? L.map(x => `${tgl(x.created_at.slice(0, 10))} • ${rp(x.pagu_lama)} → ${rp(x.pagu_baru)} • ${x.dasar}`).join('\n') : 'Belum ada riwayat.', tombol: 'Tutup', tutupSaja: true });
      },
    },
  };
}
