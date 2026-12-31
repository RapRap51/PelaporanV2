/* Rencana dan realisasi perjalanan dinas. Semua angka dihitung server. */
import { ambil, kirim } from '../inti/api.js';
import { h, rp, tgl, chip, opsi, toast, dialog, $ } from '../inti/ui.js';
import { bukaPopup, pasangTemplat } from '../inti/popup.js';
import { pilihDanUnggah } from '../inti/unggah.js';

const KENDARAAN = [['dinas', 'Kendaraan dinas (plat merah)'], ['pribadi', 'Kendaraan pribadi'], ['sewa', 'Sewa'], ['umum', 'Angkutan umum']];
const KOMPONEN = [['bbm', 'BBM'], ['tol', 'Tol'], ['transport', 'Transport (tiket, taksi)'], ['inap', 'Penginapan']];
const JENIS = { luar: 'Luar kota', dalam8: 'Dalam kota lebih dari 8 jam', dalamLe8: 'Dalam kota sampai 8 jam' };
const tanpaBiaya = h`<div class="alert warn">Total biaya Rp0: perjalanan dalam kota sampai 8 jam tidak berbiaya. Periksa kota tujuan bila ini keliru.</div>`;
const BOLEH_DIUBAH = ['draf', 'dikembalikan', 'batal'];
/* Nomor surat tugas: hanya nomor urut di tengah yang diisi. */
const SPT_AWAL = '000.1.2.3/';
const sptAkhir = tahun => `/023.3/${tahun}`;
const SPT_POLA = /^000\.1\.2\.3\/(.*)\/023\.3\/(\d{4})$/;

export async function perjadinBaru(kegiatanId, ctx) {
  return layar(ctx, await ambil(`kegiatan/${kegiatanId}`), null);
}

export async function perjadinDetail(id, ctx) {
  const p = await ambil(`perjadin/${id}`);
  return layar(ctx, await ambil(`kegiatan/${p.kegiatan_id}`), p);
}

/* Susunan isian dan hitungan, dipakai halaman rencana dan pop up. kegiatan null = kegiatannya ikut didaftarkan. */
async function susun(ctx, kegiatan, p) {
  const [tarif, pegawai, rekening, tim] = await Promise.all([
    ambil('pengaturan/perjadin'), ambil('perjadin/pegawai'), ambil(`rekening?tahun=${kegiatan?.tahun ?? ctx.tahun}`), ambil('tim'),
  ]);
  const boleh = !p || p.bisa_ubah;
  const terkunci = !!p?.terkunci;
  const mati = !boleh || terkunci ? 'disabled' : '';
  const matiTeks = boleh ? '' : 'disabled';
  const lama = Object.fromEntries((p?.peserta ?? []).map(o => [o.user_id, o]));
  for (const o of p?.peserta ?? []) {
    if (!pegawai.some(x => x.id === o.user_id)) pegawai.push({ id: o.user_id, nama: o.nama, jabatan: o.jabatan, tingkat: o.tingkat });
  }
  /* Urutan pilihan: peserta pertama menerima BBM dan tol. */
  let urutan = (p?.peserta ?? []).map(o => o.user_id);
  const isian = Object.fromEntries((p?.peserta ?? []).map(o => [o.user_id, o]));
  const kunciOrang = id => !boleh || (lama[id]?.spj_status && !BOLEH_DIUBAH.includes(lama[id].spj_status));

  const rekeningPilihan = rekening.filter(r => r.perjalanan)
    .map(r => [r.id, `${r.nama} (${tim.find(t => t.id === r.tim_id)?.nama_tim})`]);
  const awal = p ?? {
    rekening_id: kegiatan?.estimasi.map(e => e.rekening_id).find(id => rekeningPilihan.some(r => r[0] === id)) ?? (rekeningPilihan.length === 1 ? rekeningPilihan[0][0] : undefined),
    asal: 'Surabaya', tgl_berangkat: kegiatan?.tgl_mulai, tgl_kembali: kegiatan?.tgl_selesai,
    kendaraan: 'dinas', bbm_jenis: 'Pertamax (RON 92)', maksud: kegiatan?.judul,
  };
  const kota = [...new Set([...tarif.kota, awal.asal, awal.tujuan].filter(Boolean))].map(k => [k, k]);
  const bbm = k => tarif.bbm.filter(b => k === 'dinas' ? b.dinas : b.pribadi).map(b => [b.jenis, `${b.jenis} — ${rp(b.harga)}`]);

  const teks = (nama, label, nilai, attr = '') => h`<div class="fld"><label for="p_${nama}">${label}</label><input class="inp" id="p_${nama}" name="${nama}" value="${nilai}" ${attr}></div>`;
  const uang = (nama, label, nilai, attr) => teks(nama, label, nilai, h`type="number" min="0" step="1" inputmode="numeric" ${attr}`);

  const orang = (id, i) => {
    const x = pegawai.find(g => g.id === id);
    const o = isian[id] ?? {};
    const off = kunciOrang(id) ? 'disabled' : '';
    const nyata = o.nyata ?? {};
    return h`<div class="per" data-orang="${id}"><b>${x.nama}</b><small>${x.jabatan ?? ''} • tingkat ${o.tingkat ?? x.tingkat}${i === 0 ? ' • menerima BBM dan tol' : ''}</small>
      <label class="cek fld"><input type="checkbox" name="inap_${id}" ${o.menginap ? 'checked' : ''} ${off}><span>Menginap di hotel</span></label>
      <div class="g2">${uang(`hotel_${id}`, 'Harga hotel per malam (Rp)', o.hotel_harga || '', off)}${uang(`transport_${id}`, 'Angkutan umum, pulang-pergi (Rp)', o.transport || '', off)}</div>
      <details ${Object.keys(nyata).length ? 'open' : ''}><summary>Angka sesuai struk</summary><p class="hint">Kosongkan untuk memakai perkiraan. Tandai "tanpa bukti" agar masuk Daftar Pengeluaran Riil.</p>
        ${KOMPONEN.map(([k, label]) => h`<div class="g2">${uang(`n_${id}_${k}`, `${label} (Rp)`, nyata[k]?.nominal ?? '', off)}
          <div class="fld"><label class="cek"><input type="checkbox" name="t_${id}_${k}" ${nyata[k]?.tanpa_bukti ? 'checked' : ''} ${off}><span>Tanpa bukti</span></label><input class="inp" name="u_${id}_${k}" value="${nyata[k]?.uraian ?? ''}" maxlength="255" placeholder="Uraian bila tanpa bukti" aria-label="Uraian ${label}" ${off}></div></div>`)}</details>
      <div data-hasil="${id}"></div></div>`;
  };

  /* Nomor lama yang formatnya lain tetap ditampilkan utuh, tidak dipotong. */
  const cocok = SPT_POLA.exec(awal.no_spt ?? '');
  const sptLain = !!awal.no_spt && !cocok;
  const tahunSpt = tanggal => tanggal?.slice(0, 4) || cocok?.[2] || String(kegiatan?.tahun ?? ctx.tahun);
  const nomorSpt = sptLain ? teks('no_spt', 'No. surat tugas', awal.no_spt, h`maxlength="100" ${matiTeks}`)
    : h`<div class="fld"><label for="p_spt_urut">No. surat tugas</label><div class="berimbuhan"><span>${SPT_AWAL}</span><input class="inp" id="p_spt_urut" name="spt_urut" value="${cocok?.[1]}" maxlength="60" placeholder="nomor" ${matiTeks}><span data-spt-akhir>${sptAkhir(tahunSpt(awal.tgl_spt))}</span></div></div>`;

  const bidang = {    rekening: h`<div class="fld"><label for="p_rek">Rekening</label><select class="inp" id="p_rek" name="rekening_id" required ${mati}>${opsi(rekeningPilihan, awal.rekening_id, 'Pilih…')}</select></div>`,
    rute: h`<div class="g2"><div class="fld"><label for="p_asal">Kota asal</label><select class="inp" id="p_asal" name="asal" ${mati}>${opsi(kota, awal.asal)}</select></div>
        <div class="fld"><label for="p_tujuan">Kota tujuan</label><select class="inp" id="p_tujuan" name="tujuan" required ${mati}>${opsi(kota, awal.tujuan, 'Pilih…')}</select></div>
        <div id="kotakJarak" hidden>${uang('jarak_km', 'Jarak satu arah (km)', awal.jarak_km, mati)}</div></div>
      <label class="cek fld" id="kotak8" hidden><input type="checkbox" name="lebih_8_jam" ${awal.lebih_8_jam ? 'checked' : ''} ${mati}><span>Lebih dari 8 jam</span></label>
      <div class="g2">${teks('tgl_berangkat', 'Tanggal berangkat', awal.tgl_berangkat, h`type="date" required ${mati}`)}${teks('tgl_kembali', 'Tanggal kembali', awal.tgl_kembali, h`type="date" required ${mati}`)}</div>`,
    penugasan: h`<div class="fld"><label for="p_maksud">Maksud perjalanan</label><textarea class="inp" id="p_maksud" name="maksud" maxlength="500" required ${matiTeks}>${awal.maksud}</textarea></div>
      ${teks('dasar', 'Dasar penugasan (nota dinas atau undangan)', awal.dasar, h`maxlength="500" required ${matiTeks}`)}
      <div class="g2">${nomorSpt}${teks('tgl_spt', 'Tanggal surat tugas', awal.tgl_spt, h`type="date" ${matiTeks}`)}</div>`,
    kendaraan: h`<div class="g2"><div class="fld"><label for="p_kend">Jenis kendaraan</label><select class="inp" id="p_kend" name="kendaraan" ${mati}>${opsi(KENDARAAN, awal.kendaraan)}</select></div>
        <div class="fld" data-bermotor><label for="p_bbm">Jenis BBM</label><select class="inp" id="p_bbm" name="bbm_jenis" ${mati}>${opsi(bbm(awal.kendaraan), awal.bbm_jenis)}</select></div></div>
      <div class="g2" data-bermotor><div>${uang('bbm_harga', 'Harga BBM per liter (Rp)', p?.bbm_harga || '', h`placeholder="Otomatis bila kosong" ${mati}`)}<p class="hint" id="stdBbm"></p></div>
        <div>${uang('tol', 'Tol pulang-pergi (Rp)', p ? p.tol : '', h`placeholder="Otomatis bila kosong" ${mati}`)}<p class="hint" id="stdTol"></p></div></div>`,
    peserta: h`<div class="pick">${pegawai.map(g => h`<label><input type="checkbox" name="pilih" value="${g.id}" ${urutan.includes(g.id) ? 'checked' : ''} ${!boleh || kunciOrang(g.id) ? 'disabled' : ''}><span><b>${g.nama}</b>${g.jabatan ?? ''} • tingkat ${g.tingkat}</span></label>`)}</div>
      <p class="hint">Nama tidak ada? Admin perlu mengisi tingkat biayanya di menu Akun.</p>
      <div id="orang">${urutan.map(orang)}</div>
      <div id="ringkas" aria-live="polite"></div>`,
  };

  let nomor = 0;
  let hasil = null;
  let wadah = null;
  const form = () => (wadah?.isConnected ? wadah : null);
  const nilai = nama => form().elements.namedItem(nama);
  const angka = nama => { const v = nilai(nama)?.value ?? ''; return v === '' ? null : Number(v); };

  const bacaOrang = id => ({
    user_id: id, menginap: nilai(`inap_${id}`).checked, hotel_harga: angka(`hotel_${id}`) ?? 0, transport: angka(`transport_${id}`) ?? 0,
    nyata: Object.fromEntries(KOMPONEN.map(([k]) => [k, { nominal: angka(`n_${id}_${k}`), tanpa_bukti: nilai(`t_${id}_${k}`).checked, uraian: nilai(`u_${id}_${k}`).value }]).filter(([, v]) => v.nominal !== null)),
  });

  const data = () => ({
    id: p?.id ?? null, kegiatan_id: kegiatan?.id ?? null, rekening_id: angka('rekening_id'),
    ...Object.fromEntries(['asal', 'tujuan', 'tgl_berangkat', 'tgl_kembali', 'maksud', 'dasar', 'kendaraan'].map(k => [k, nilai(k).value])),
    no_spt: sptLain ? nilai('no_spt').value || null : nilai('spt_urut').value.trim() ? SPT_AWAL + nilai('spt_urut').value.trim() + sptAkhir(tahunSpt(nilai('tgl_spt').value)) : null, tgl_spt: nilai('tgl_spt').value || null,
    bbm_jenis: nilai('kendaraan').value === 'umum' ? null : nilai('bbm_jenis').value,
    lebih_8_jam: nilai('lebih_8_jam').checked, jarak_km: angka('jarak_km'), bbm_harga: angka('bbm_harga'), tol: angka('tol'),
    peserta: urutan.map(bacaOrang),
  });

  async function hitung() {
    const f = form();
    if (!f) return;
    const asal = nilai('asal').value, tujuan = nilai('tujuan').value;
    const adaJarak = asal === tujuan || tarif.jarak[`${asal}|${tujuan}`] !== undefined || tarif.jarak[`${tujuan}|${asal}`] !== undefined;
    $('kotakJarak').hidden = !tujuan || adaJarak;
    $('kotak8').hidden = asal !== tujuan;
    const bermotor = nilai('kendaraan').value !== 'umum';
    f.querySelectorAll('[data-bermotor]').forEach(el => { el.hidden = !bermotor; });
    urutan.forEach(id => { nilai(`transport_${id}`).closest('.fld').hidden = bermotor; });
    hasil = null;
    const ini = ++nomor;
    if (!tujuan || !urutan.length) { $('ringkas').innerHTML = h`<p class="hint">Pilih tujuan dan peserta untuk melihat hitungan.</p>`.s; return; }

    let r;
    try {
      r = await kirim('perjadin/hitung', data());
    } catch (e) {
      if (ini === nomor && form()) $('ringkas').innerHTML = h`<div class="alert warn">${e.message}</div>`.s;
      return;
    }
    if (ini !== nomor || !form()) return;
    hasil = r.hasil;
    if (bermotor) {
      if (!nilai('bbm_harga').value) nilai('bbm_harga').value = r.bbm_harga;
      if (!nilai('tol').value) nilai('tol').value = r.tol;
      $('stdBbm').textContent = `Standar: ${rp(r.standar.bbm_harga)}`;
      $('stdTol').textContent = `Standar: ${rp(r.standar.tol)}`;
    }
    urutan.forEach((id, i) => {
      const b = r.hasil.peserta[i];
      const baris = [['Uang harian', b.harian], ['BBM', b.bbm], ['Tol', b.tol], ['Transport', b.transport], [`Penginapan (${b.malam} malam)`, b.inap]].filter(x => x[1]);
      const perkiraanBbm = i === 0 ? Math.round(r.hasil.liter * r.bbm_harga) : 0;
      const struk = angka(`n_${id}_bbm`);
      f.querySelector(`[data-hasil="${id}"]`).innerHTML = h`${baris.map(([l, v]) => h`<div class="kv"><span>${l}</span><b>${rp(v)}</b></div>`)}
        <div class="kv tot"><span>Total</span><b>${rp(b.total)}</b></div>${struk > perkiraanBbm ? h`<div class="alert warn">BBM di atas perkiraan jarak (${rp(perkiraanBbm)}).</div>` : ''}`.s;
    });
    $('ringkas').innerHTML = h`<p class="hint">${JENIS[r.hasil.jenis]} • ${r.hasil.hari} hari • ${r.hasil.km_pp} km pulang-pergi</p><div class="grand"><span>Total semua peserta</span><b>${rp(r.hasil.total)}</b></div>${r.hasil.total ? '' : tanpaBiaya}`.s;
  }

  /* Jenis BBM, harga, dan tol mengikuti pilihan: isian lama dikosongkan agar server mengisinya lagi. */
  const ganti = el => {
    if (el.name === 'kendaraan') nilai('bbm_jenis').innerHTML = opsi(bbm(el.value), nilai('bbm_jenis').value).s;
    if (['kendaraan', 'bbm_jenis'].includes(el.name)) nilai('bbm_harga').value = '';
    if (['asal', 'tujuan'].includes(el.name)) { nilai('tol').value = ''; nilai('jarak_km').value = ''; }
  };

  const pilih = el => {
    const id = Number(el.value);
    for (const x of urutan) isian[x] = { ...isian[x], ...bacaOrang(x) };
    urutan = el.checked ? [...urutan, id] : urutan.filter(x => x !== id);
    $('orang').innerHTML = urutan.map(orang).join('');
  };

  /* Satu pendengar untuk semua isian: sesuaikan yang bergantung, lalu hitung ulang. */
  const pasang = f => {
    wadah = f;
    f.addEventListener('change', e => {
      ganti(e.target);
      if (e.target.name === 'tgl_spt' && !sptLain) f.querySelector('[data-spt-akhir]').textContent = sptAkhir(tahunSpt(e.target.value));
      if (e.target.name === 'pilih') pilih(e.target);
      hitung();
    });
    hitung();
  };

  return { bidang, pasang, data, tim, rekeningPilihan, boleh, terkunci, hasil: () => hasil, peserta: () => urutan.map(id => pegawai.find(g => g.id === id)) };
}

async function layar(ctx, kegiatan, p) {
  const s = await susun(ctx, kegiatan, p);
  const { bidang, boleh, terkunci, data } = s;

  const html = h`<div class="ttl"><div class="grow"><h1>Perjalanan dinas</h1><p>${kegiatan.judul}</p></div>
    <div class="menu"><a class="btn ghost" href="#/kegiatan-detail/${kegiatan.id}">‹ Kegiatan</a>${p ? h`<a class="btn ghost" href="#/perjadin-dok/${p.id}/surat-tugas">Dokumen cetak</a>` : ''}</div></div>
  ${terkunci && boleh ? h`<div class="alert info">Sudah ada SPJ yang diajukan. Data perjalanan terkunci; peserta yang SPJ-nya masih Draf atau Dikembalikan tetap bisa diperbaiki.</div>` : ''}
  <form class="card" data-kirim="simpan">
    ${bidang.rekening}${bidang.rute}${bidang.penugasan}
    <h2>Kendaraan</h2>${bidang.kendaraan}
    <h2>Peserta</h2>${bidang.peserta}
    ${boleh ? h`<div class="aksi"><button class="btn ghost">Simpan</button>${p ? h`<button type="button" class="btn" data-aksi="buat-spj">Buat SPJ</button>` : ''}</div>` : ''}
  </form>
  ${p ? h`<section class="card"><h2>SPJ perjalanan ini</h2><div class="list">${p.peserta.some(o => o.spj_id) ? p.peserta.filter(o => o.spj_id).map(o => h`<a class="it" href="#/spj-detail/${o.spj_id}"><span class="grow"><b>${o.nama}</b></span>${chip(o.spj_status)}</a>`) : h`<p class="hint">Belum dibuat.</p>`}</div></section>` : ''}`;

  const simpan = async () => {
    const hasil = p ? await kirim(`perjadin/${p.id}`, data(), 'PUT') : await kirim('perjadin', data());
    return hasil.id;
  };

  return {
    html,
    siap: wadah => s.pasang(wadah.querySelector('form[data-kirim=simpan]')),
    aksi: {
      'buat-spj': async () => {
        const isi = await dialog('Buat SPJ', {
          pesan: 'Rencana disimpan dulu, lalu dibuat satu SPJ per peserta. SPJ yang masih Draf ikut diperbarui. Tanggal lunas diisi belakangan di halaman tiap SPJ.', tombol: 'Buat',
          isian: [
            { nama: 'bayar', label: 'Cara bayar', jenis: 'select', opsi: [['TRANSFER', 'Transfer'], ['TUNAI', 'Tunai']] },
            { nama: 'metode', label: 'Mekanisme', jenis: 'select', opsi: [['GU', 'GU'], ['LS', 'LS']] },
          ],
        });
        if (!isi) return;
        await simpan();
        const hasil = await kirim(`perjadin/${p.id}/spj`, isi);
        toast(hasil.dilewati.length ? `Tanpa biaya, tidak dibuatkan SPJ: ${hasil.dilewati.join(', ')}.` : `${hasil.spj.length} SPJ siap. Lengkapi dokumennya.`);
        ctx.muat();
      },
    },
    kirim: {
      simpan: async () => {
        const id = await simpan();
        toast('Rencana perjalanan tersimpan.');
        ctx.buka('perjadin', id);
      },
    },
  };
}

export async function bukaPerjadinBaru(ctx) {
  const s = await susun(ctx, null, null);
  const pilihTim = ctx.punya('koordinator') || !ctx.saya.tim_id;
  let dasar = null;
  let form = null;
  const nilai = nama => form.elements.namedItem(nama);
  const isi = () => {
    const { id, kegiatan_id, ...data } = s.data();
    return {
      ...data,
      kegiatan: {
        tim_id: nilai('tim_id')?.value ? Number(nilai('tim_id').value) : null,
        mendesak: nilai('mendesak').checked, alasan: nilai('alasan').value || null, dasar_berkas_id: dasar,
      },
    };
  };

  bukaPopup({
    judul: 'Perjalanan Dinas',
    keterangan: `Anggaran ${ctx.tahun}. Kegiatannya ikut terdaftar.`,
    lebar: true,
    langkah: [
      {
        nama: 'Penugasan',
        isi: h`${s.bidang.penugasan}${s.bidang.rekening}
          ${pilihTim ? h`<div class="fld"><label for="p_tim">Tim pelaksana</label><select class="inp" id="p_tim" name="tim_id" required>${opsi(s.tim.map(t => [t.id, t.nama_tim]), ctx.saya.tim_id, 'Pilih…')}</select></div>` : ''}
          <label class="cek fld"><input type="checkbox" name="mendesak"><span><b>Perjalanan mendesak</b><small>Didaftarkan setelah dilaksanakan, paling lambat 3 hari kerja sesudah selesai.</small></span></label>
          <div id="mendesak" hidden><div class="fld"><label for="p_alasan">Alasan mendesak</label><textarea class="inp" id="p_alasan" name="alasan" maxlength="1000" required></textarea></div>
            <div class="fld"><button type="button" class="btn ghost" data-p="unggah-dasar">Unggah dasar pelaksanaan</button> <span class="hint" id="namaDasar">Undangan, disposisi, atau nota dinas.</span></div></div>`,
      },
      { nama: 'Rute & kendaraan', isi: h`${s.bidang.rute}${s.bidang.kendaraan}` },
      {
        nama: 'Peserta & biaya',
        isi: s.bidang.peserta,
        periksa: () => {
          if (!s.peserta().length) throw new Error('Pilih paling sedikit satu peserta.');
          if (!s.hasil()) throw new Error('Hitungan biaya belum selesai atau belum bisa dibuat. Periksa isian, lalu coba lagi.');
        },
      },
    ],
    ringkasan: () => {
      const d = s.data(), r = s.hasil();
      return h`<div class="kv"><span>Maksud</span><b>${d.maksud}</b></div>
        <div class="kv"><span>Rute</span><b>${d.asal} – ${d.tujuan}</b></div>
        <div class="kv"><span>Tanggal</span><b>${tgl(d.tgl_berangkat)}${d.tgl_kembali !== d.tgl_berangkat ? ` s.d. ${tgl(d.tgl_kembali)}` : ''}</b></div>
        <div class="kv"><span>Rekening</span><b>${s.rekeningPilihan.find(x => x[0] === d.rekening_id)?.[1]}</b></div>
        ${s.peserta().map((o, i) => h`<div class="kv"><span>${o.nama}</span><b>${rp(r.peserta[i].total)}</b></div>`)}
        <div class="kv tot"><span>Total biaya</span><b>${rp(r.total)}</b></div>${r.total ? '' : tanpaBiaya}`;
    },
    siap: f => {
      form = f;
      pasangTemplat(f.elements.namedItem('maksud'))('perjadin');
      s.pasang(f);
      f.elements.namedItem('mendesak').addEventListener('change', e => { $('mendesak').hidden = !e.target.checked; });
    },
    klik: async el => {
      if (el.dataset.p !== 'unggah-dasar') return;
      try {
        const hasil = await pilihDanUnggah();
        if (hasil) { dasar = hasil.id; $('namaDasar').textContent = 'Terunggah: ' + hasil.nama; }
      } catch (e) { toast(e.message); }
    },
    simpan: async () => {
      const p = await kirim('perjadin', isi());
      toast('Perjalanan dinas tersimpan.');
      ctx.buka('perjadin', p.id);
    },
  });
}
