import { ambil, kirim } from '../inti/api.js';
import { h, rp, tgl, waktu, chip, toast, dialog, isoTanggal, POSISI } from '../inti/ui.js';
import { pilihDanUnggah } from '../inti/unggah.js';

const TAHAP = [['draf', 'Draf'], ['diajukan', 'Diajukan'], ['terverifikasi', 'Verifikasi'], ['draft_bku', 'Draft BKU'], ['terkirim', 'Terkirim'], ['selesai', 'Selesai']];
const AKSI = {
  ajukan: ['Ajukan', 'SPJ akan terkunci dan diperiksa pengelola keuangan. Serahkan juga berkas fisiknya.'],
  verifikasi: ['Verifikasi', 'Berkas fisik yang dicentang sudah lengkap dan sesuai.'],
  validasi: ['Validasi', 'SPJ ini sah dan masuk Draft BKU.'],
  kembalikan: ['Kembalikan', null], batal: ['Batalkan SPJ', null], koreksi: ['Koreksi', null],
  selesai: ['Tandai selesai', 'Nominalnya dihitung sebagai Realisasi.'],
};
const NAMA_AKSI = { buat: 'Dibuat', ubah: 'Diubah', unggah: 'Unggah dokumen', tidak_berlaku: 'Tidak berlaku', ajukan: 'Diajukan', verifikasi: 'Diverifikasi', validasi: 'Divalidasi', kembalikan: 'Dikembalikan', batal: 'Dibatalkan', kirim: 'Terkirim', selesai: 'Selesai', koreksi: 'Koreksi', terima_berkas: 'Berkas diterima' };
const KOLOM = { uraian: 'uraian', nominal: 'nominal', rekening_id: 'rekening', jenis_belanja_id: 'jenis belanja', penerima_id: 'penerima', bayar: 'cara bayar', metode: 'mekanisme', tgl_lunas: 'tanggal lunas', epurch: 'e-purchasing', rincian: 'rincian perjalanan', komponen: 'komponen biaya' };

function perubahan(json) {
  if (!json) return '';
  const data = typeof json === 'string' ? JSON.parse(json) : json;
  const teks = v => v === null ? '-' : typeof v === 'object' ? 'diubah' : String(v);
  return Object.entries(data).map(([k, [lama, baru]]) => h`<small>${KOLOM[k] ?? k}: ${teks(lama)} → ${teks(baru)}</small>`);
}

export default async function spjDetail(id, ctx) {
  const s = await ambil(`spj/${id}`);
  const bisa = a => s.aksi.includes(a);
  const periksa = bisa('verifikasi');
  const posisiTahap = TAHAP.findIndex(t => t[0] === s.status);
  const kembali = s.status === 'dikembalikan' ? s.riwayat.filter(r => ['kembalikan', 'koreksi'].includes(r.aksi)).pop() : null;

  /* Dokumen satu perjalanan yang sama bisa sekaligus dipasang ke SPJ peserta lain. */
  const BERSAMA = ['spt', 'undangan', 'nd', 'laporan', 'dok_kegiatan'];
  const semua = id => !!document.querySelector(`[data-semua="${id}"]`)?.checked;

  const dokumen = d => h`<div class="dk ${d.berkas_id ? 'ok' : ''}"><i>${d.tidak_berlaku ? '–' : d.berkas_id ? '✓' : '!'}</i>
    <div class="grow"><b>${d.nama}</b>
      ${d.berkas_id ? h`<small><a href="/api/berkas/${d.berkas_id}" target="_blank" rel="noopener">Buka berkas</a>${d.fisik ? ' • fisik sudah dicek' : ''}</small>` : ''}
      ${d.tidak_berlaku ? h`<small class="merah">Tidak berlaku: ${d.alasan}</small>` : ''}
      ${periksa && !d.tidak_berlaku ? h`<label class="cek"><input type="checkbox" name="fisik" value="${d.checklist_id}"><span>Berkas fisik ada dan sesuai</span></label>` : ''}
      ${s.bisa_ubah && s.perjadin_id && BERSAMA.includes(d.kode) ? h`<label class="cek"><input type="checkbox" data-semua="${d.checklist_id}"><span>Pakai juga untuk peserta lain</span></label>` : ''}</div>
    ${s.bisa_ubah ? h`<div class="dka"><button class="btn ghost kecil" data-aksi="unggah" data-id="${d.checklist_id}">${d.berkas_id ? 'Ganti' : 'Unggah'}</button>${d.tidak_berlaku ? '' : h`<button class="btn ghost kecil" data-aksi="tidak-berlaku" data-id="${d.checklist_id}">Tidak berlaku</button>`}</div>` : ''}</div>`;

  const html = h`<div class="ttl"><div class="grow"><h1>SPJ ${s.id}</h1><p>${s.kegiatan.judul}</p></div>
    <div class="menu"><a class="btn ghost" href="#/spj">‹ Kembali ke SPJ</a><a class="btn ghost" href="#/kegiatan-detail/${s.kegiatan.id}">Kegiatan</a>${s.perjadin_id ? h`<a class="btn ghost" href="#/perjadin/${s.perjadin_id}">Rencana perjalanan</a>` : s.bisa_ubah ? h`<a class="btn ghost" href="#/spj-ubah/${s.id}">Ubah data</a>` : ''}<a class="btn ghost" href="#/kuitansi/${s.id}">Kuitansi</a><a class="btn ghost" href="#/kendali/${s.id}">Lembar kendali</a></div></div>
  ${kembali ? h`<div class="alert bad"><b>Dikembalikan oleh ${kembali.nama}:</b> ${kembali.catatan}</div>` : ''}
  <div class="cols"><div><section class="card"><div class="row"><h2 class="grow">Ringkasan</h2>${s.kegiatan.mendesak ? h`<span class="chip bad">Mendesak</span>` : ''}${chip(s.status)}</div>
    ${posisiTahap >= 0 ? h`<div class="steps s7">${TAHAP.map(([, l], i) => h`<span class="${i <= posisiTahap ? 'done' : i === posisiTahap + 1 ? 'cur' : ''}"><i>${i <= posisiTahap ? '✓' : i + 1}</i>${l}</span>`)}</div>` : ''}
    <p class="maksud"><b>${s.uraian}</b></p>
    <div class="kv"><span>Nominal</span><b>${rp(s.nominal)}</b></div>
    <div class="kv"><span>Penerima</span><b>${s.penerima_nama ?? s.penerima?.nama ?? '-'}</b></div>
    <div class="kv"><span>Rekening</span><b>${s.rekening.nama}<small>${s.rekening.kode}</small></b></div>
    <div class="kv"><span>Jenis</span><b>${s.jenis_belanja.nama} • ${s.metode} • ${s.bayar}${s.epurch ? ' • e-purchasing' : ''}</b></div>
    <div class="kv"><span>Tanggal lunas</span><b>${tgl(s.tgl_lunas)}</b></div>
    ${s.bisa_ubah ? h`<form class="lunas" data-kirim="lunas"><input class="inp" type="date" name="tgl_lunas" value="${isoTanggal(s.tgl_lunas)}" aria-label="Tanggal lunas" required><button class="btn ghost kecil">Simpan tanggal</button></form>
    ${s.tgl_lunas ? '' : h`<p class="hint">Isi setelah uangnya dibayarkan. Wajib sebelum SPJ diajukan.</p>`}` : ''}
    <div class="kv"><span>Pembuat</span><b>${s.pemilik.nama}</b></div>
    <div class="kv"><span>Berkas fisik di</span><b>${POSISI[s.posisi_berkas]}</b></div>
    <div class="aksi">${s.bisa_terima.filter(p => p !== s.posisi_berkas).map(p => h`<button class="btn ghost" data-aksi="terima" data-posisi="${p}">Berkas sudah saya terima (${POSISI[p]})</button>`)}
      ${s.aksi.map(a => h`<button class="btn ${['kembalikan', 'batal', 'koreksi'].includes(a) ? 'ghost' : ''}" data-aksi="alur" data-alur="${a}">${AKSI[a][0]}</button>`)}</div></section></div>
  <div><section class="card"><h2>Dokumen (${s.dokumen.filter(d => d.berkas_id || d.tidak_berlaku).length} dari ${s.dokumen.length})</h2><p class="hint">Maksimal 300 KB per berkas. Foto dikecilkan otomatis.</p>${s.dokumen.map(dokumen)}<div class="aksi"><a class="btn ghost" href="#/spj">‹ Kembali ke SPJ</a></div></section>
    <section class="card"><h2>Riwayat</h2>${s.riwayat.slice().reverse().map(r => h`<div class="kv"><span>${NAMA_AKSI[r.aksi] ?? r.aksi}<small>${r.nama}${r.catatan ? h` • ${r.aksi === 'terima_berkas' ? POSISI[r.catatan] : r.catatan}` : ''}</small>${perubahan(r.perubahan)}</span><small>${waktu(r.created_at)}</small></div>`)}</section></div></div>`;

  const segar = pesan => { toast(pesan); ctx.muat(); };

  return {
    html,
    kirim: {
      lunas: async data => { await kirim(`spj/${s.id}`, { tgl_lunas: data.get('tgl_lunas') }, 'PUT'); segar('Tanggal lunas tersimpan.'); },
    },
    aksi: {
      unggah: async el => {
        const semua_peserta = semua(el.dataset.id);
        const berkas = await pilihDanUnggah();
        if (!berkas) return;
        const { disalin } = await kirim(`spj/${s.id}/dokumen/${el.dataset.id}`, { berkas_id: berkas.id, semua_peserta }, 'PUT');
        segar(disalin ? `Dokumen terunggah, juga untuk ${disalin} peserta lain.` : 'Dokumen terunggah.');
      },
      'tidak-berlaku': async el => {
        const semua_peserta = semua(el.dataset.id);
        const isi = await dialog('Tandai tidak berlaku', { pesan: 'Alasannya dibaca verifikator.', isian: [{ nama: 'alasan', label: 'Alasan', jenis: 'textarea', wajib: true }], tombol: 'Simpan' });
        if (!isi) return;
        const { disalin } = await kirim(`spj/${s.id}/dokumen/${el.dataset.id}`, { tidak_berlaku: true, alasan: isi.alasan, semua_peserta }, 'PUT');
        segar(disalin ? `Ditandai tidak berlaku, juga untuk ${disalin} peserta lain.` : 'Ditandai tidak berlaku.');
      },
      terima: async el => {
        await kirim(`spj/${s.id}/berkas-fisik`, { posisi: el.dataset.posisi });
        segar('Posisi berkas dicatat.');
      },
      alur: async el => {
        const aksi = el.dataset.alur;
        const [judul, pesan] = AKSI[aksi];
        const data = { aksi };
        if (aksi === 'verifikasi') data.fisik = [...document.querySelectorAll('input[name=fisik]:checked')].map(c => Number(c.value));
        const isi = await dialog(judul + '?', pesan ? { pesan } : { isian: [{ nama: 'catatan', label: 'Catatan', jenis: 'textarea', wajib: true, maks: 1000 }], tombol: judul });
        if (!isi) return;
        if (isi.catatan !== undefined) data.catatan = isi.catatan;
        await kirim(`spj/${s.id}/aksi`, data);
        segar(judul + ': tersimpan.');
      },
    },
  };
}
