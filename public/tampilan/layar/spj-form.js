import { ambil, kirim } from '../inti/api.js';
import { h, rp, opsi, toast, isoTanggal, $ } from '../inti/ui.js';

const ALAT = ['Kendaraan Dinas', 'Kendaraan Sewa', 'Kendaraan Pribadi', 'Kendaraan Umum', 'Kereta Api', 'Pesawat Udara', 'Transport Lokal'];

export async function spjBaru(kegiatanId, ctx) {
  const kegiatan = await ambil(`kegiatan/${kegiatanId}`);
  return formulir(ctx, kegiatan, null);
}

export async function spjUbah(id, ctx) {
  const spj = await ambil(`spj/${id}`);
  if (spj.perjadin_id) return { html: h`<section class="card"><h2>SPJ dari perjalanan dinas</h2><p>Nominal dan rinciannya diubah lewat rencana perjalanannya.</p><div class="aksi"><a class="btn ghost" href="#/perjadin/${spj.perjadin_id}">Buka rencana perjalanan</a></div></section>` };
  return formulir(ctx, spj.kegiatan, spj);
}

async function formulir(ctx, kegiatan, spj) {
  const [rekening, jenis, penerima, tim] = await Promise.all([ambil(`rekening?tahun=${kegiatan.tahun}`), ambil('jenis'), ambil('penerima'), ambil('tim')]);
  const awal = spj ?? { rekening_id: kegiatan.estimasi?.[0]?.rekening_id, bayar: 'TRANSFER', metode: 'GU', rincian: {} };
  const rinci = awal.rincian ?? {};

  /* Jenis belanja mengikuti rekening yang dipilih. */
  const jenisUntuk = rekeningId => {
    const boleh = rekening.find(r => String(r.id) === String(rekeningId))?.jenis_boleh;
    return jenis.filter(j => !boleh || boleh.includes(j.kode)).map(j => [j.id, j.nama]);
  };
  const perjadin = jenisId => jenis.find(j => String(j.id) === String(jenisId))?.kode === 'perjadin';
  const pilihanAwal = jenisUntuk(awal.rekening_id);
  const jenisAwal = awal.jenis_belanja_id ?? (pilihanAwal.length === 1 ? pilihanAwal[0][0] : '');

  const html = h`<div class="ttl"><div class="grow"><h1>${spj ? 'Ubah SPJ' : 'SPJ baru'}</h1><p>${kegiatan.judul}</p></div></div>
  <form class="card" data-kirim="simpan">
    <div class="fld"><label for="rek">Rekening</label><select class="inp" id="rek" name="rekening_id" data-ubah="rekening" required>${opsi(rekening.map(r => [r.id, `${r.nama} (${tim.find(t => t.id === r.tim_id)?.nama_tim})`]), awal.rekening_id, 'Pilih…')}</select></div>
    <div class="fld"><label for="jns">Jenis belanja</label><select class="inp" id="jns" name="jenis_belanja_id" data-ubah="jenis" required>${opsi(pilihanAwal, jenisAwal, 'Pilih…')}</select></div>
    <div class="g2"><div class="fld"><label for="nom">Nominal (Rp)</label><input class="inp" id="nom" name="nominal" type="number" min="1" step="1" inputmode="numeric" value="${awal.nominal}" required></div>
      <div class="fld"><label for="byr">Cara bayar</label><select class="inp" id="byr" name="bayar">${opsi([['TRANSFER', 'Transfer'], ['TUNAI', 'Tunai']], awal.bayar)}</select></div>
      <div class="fld"><label for="mtd">Mekanisme</label><select class="inp" id="mtd" name="metode">${opsi([['GU', 'GU'], ['LS', 'LS']], awal.metode)}</select></div>
      <div class="fld"><label for="lns">Tanggal lunas</label><input class="inp" id="lns" name="tgl_lunas" type="date" value="${isoTanggal(awal.tgl_lunas)}"></div></div>
    <label class="cek fld"><input type="checkbox" name="epurch" ${awal.epurch ? 'checked' : ''}><span><b>Pembelian lewat e-purchasing</b><small>Menambah dokumen wajib.</small></span></label>
    <div class="fld"><label for="pnr">Penerima</label><select class="inp" id="pnr" name="penerima_id">${opsi(penerima.map(p => [p.id, p.nama]), awal.penerima_id, 'Pilih…')}</select><p class="hint">Belum ada di daftar? Minta Admin atau Koordinator menambahkannya di menu Penerima.</p></div>
    <fieldset id="rincian" ${perjadin(jenisAwal) ? '' : 'hidden'}><legend>Perjalanan dinas</legend>
      <div class="g2"><div class="fld"><label for="tmp">Tempat tujuan</label><input class="inp" id="tmp" name="tempat" value="${rinci.tempat}" maxlength="255"></div>
      <div class="fld"><label for="tga">Tanggal berangkat</label><input class="inp" id="tga" name="tgl_a" type="date" value="${rinci.tgl_a}"></div>
      <div class="fld"><label for="tgb">Tanggal kembali</label><input class="inp" id="tgb" name="tgl_b" type="date" value="${rinci.tgl_b}"></div>
      <div class="fld"><label for="spt">No. SPT</label><input class="inp" id="spt" name="no_spt" value="${rinci.no_spt}" maxlength="255"></div>
      <div class="fld"><label for="tspt">Tanggal SPT</label><input class="inp" id="tspt" name="tgl_spt" type="date" value="${rinci.tgl_spt}"></div>
      <div class="fld"><label for="alt">Alat angkutan</label><select class="inp" id="alt" name="alat">${opsi(ALAT.map(a => [a, a]), rinci.alat, 'Pilih…')}</select></div></div>
      <div class="fld"><label for="rgk">Dalam rangka</label><textarea class="inp" id="rgk" name="rangka" maxlength="255">${rinci.rangka}</textarea></div></fieldset>
    <div class="fld"><label for="urn">Uraian</label><textarea class="inp" id="urn" name="uraian" maxlength="1000" placeholder="Kosongkan agar disusun otomatis">${awal.uraian}</textarea><p class="hint">Kosongkan untuk disusun dari templat jenis belanja.</p></div>
    <p class="hint">Dokumen diunggah setelah disimpan.</p>
    <div class="aksi"><a class="btn ghost" href="${spj ? `#/spj-detail/${spj.id}` : `#/kegiatan-detail/${kegiatan.id}`}">Batal</a><button class="btn">Simpan</button></div>
  </form>`;

  const tampilkanRincian = () => { $('rincian').hidden = !perjadin($('jns').value); };

  return {
    html,
    ubah: {
      rekening: el => {
        const pilihan = jenisUntuk(el.value);
        const kini = $('jns').value;
        const tetap = pilihan.some(p => String(p[0]) === kini) ? kini : (pilihan.length === 1 ? pilihan[0][0] : '');
        $('jns').innerHTML = opsi(pilihan, tetap, 'Pilih…').s;
        tampilkanRincian();
      },
      jenis: tampilkanRincian,
    },
    kirim: {
      simpan: async data => {
        const rincian = perjadin(data.get('jenis_belanja_id'))
          ? Object.fromEntries(['rangka', 'tempat', 'tgl_a', 'tgl_b', 'no_spt', 'tgl_spt', 'alat'].map(k => [k, data.get(k) || null]))
          : null;
        const isi = {
          rekening_id: Number(data.get('rekening_id')), jenis_belanja_id: Number(data.get('jenis_belanja_id')),
          penerima_id: data.get('penerima_id') ? Number(data.get('penerima_id')) : null,
          nominal: Number(data.get('nominal')), bayar: data.get('bayar'), metode: data.get('metode'), epurch: data.has('epurch'),
          tgl_lunas: data.get('tgl_lunas') || null, uraian: data.get('uraian'), rincian,
        };
        const hasil = spj ? await kirim(`spj/${spj.id}`, isi, 'PUT') : await kirim('spj', { kegiatan_id: kegiatan.id, ...isi });
        toast(`SPJ tersimpan (${rp(hasil.nominal)}).`);
        ctx.buka('spj-detail', hasil.id);
      },
    },
  };
}
