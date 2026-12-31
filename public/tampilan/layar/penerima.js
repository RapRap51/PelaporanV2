import { ambil, kirim } from '../inti/api.js';
import { h, toast, dialog, $ } from '../inti/ui.js';
import { pilihBerkas } from '../inti/unggah.js';

const KATEGORI = [['orang', 'Perorangan'], ['perusahaan', 'Perusahaan']];
const JENIS = { pegawai: 'Pegawai', perorangan: 'Perorangan' };
/* [kolom, label, wajib]; urutannya mengikuti template unggah. */
const BIDANG = {
  orang: [['nama', 'Nama', true], ['nip', 'NIP'], ['nik', 'NIK'], ['npwp', 'NPWP'], ['pangkat', 'Pangkat / golongan'], ['jabatan', 'Jabatan'], ['instansi', 'Instansi'], ['telp', 'No. telepon'],
    ['bank', 'Bank'], ['cabang', 'Cabang'], ['no_rekening', 'No. rekening'], ['nama_rekening', 'Nama pada rekening']],
  perusahaan: [['nama', 'Nama usaha', true], ['nama_kontak', 'Nama kontak'], ['nik', 'NIK kontak'], ['npwp', 'NPWP'], ['jabatan', 'Jabatan'], ['telp', 'No. telepon'],
    ['bank', 'Bank'], ['cabang', 'Cabang'], ['no_rekening', 'No. rekening'], ['nama_rekening', 'Nama pada rekening']],
};
const STATUS = { baru: ['Baru', 'ok'], berubah: ['Diperbarui', 'acc'], tetap: ['Sama', ''], salah: ['Perlu diperbaiki', 'bad'] };
let kategori = 'orang';
let cari = '';

export default async function penerima(_, ctx) {
  const daftar = await ambil('penerima');
  const ubahBoleh = ctx.punya('admin', 'koordinator');
  const milik = p => (p.jenis === 'penyedia') === (kategori === 'perusahaan');
  let berkas = null;

  const isi = () => {
    const q = cari.toLowerCase();
    const L = daftar.filter(p => milik(p) && (!q || `${p.nama} ${p.nama_kontak ?? ''}`.toLowerCase().includes(q)));
    return L.length === 0 ? h`<p class="hint">${q ? 'Tidak ada yang cocok.' : 'Belum ada.'}</p>` : h`${L.map(p => h`<div class="it"><span class="grow"><b>${p.nama}</b><small>${[
      kategori === 'orang' ? JENIS[p.jenis] : p.nama_kontak, p.jabatan, p.instansi, p.bank ? `${p.bank} ${p.no_rekening ?? ''}` : '', p.npwp ? `NPWP ${p.npwp}` : '',
    ].filter(Boolean).join(' • ')}</small></span>
      ${ubahBoleh ? h`<button class="btn ghost kecil" data-aksi="ubah" data-id="${p.id}">Ubah</button><button class="btn ghost kecil" data-aksi="hapus" data-id="${p.id}">Hapus</button>` : ''}</div>`)}`;
  };

  const html = h`<div class="ttl"><div class="grow"><h1>Penerima</h1><p>Yang menerima pembayaran: perorangan dan perusahaan.</p></div>
    ${ubahBoleh ? h`<div class="menu"><button class="btn" data-aksi="tambah">+ Penerima</button><button class="btn ghost" data-aksi="template">Unduh template</button><button class="btn ghost" data-aksi="unggah">Unggah</button></div>` : ''}</div>
  <section class="card"><div class="tahap">${KATEGORI.map(([k, l]) => h`<button type="button" data-aksi="kategori" data-k="${k}" class="${kategori === k ? 'on' : ''}" aria-pressed="${kategori === k}">${l} (${daftar.filter(p => (p.jenis === 'penyedia') === (k === 'perusahaan')).length})</button>`)}</div>
    <div id="pratinjau" aria-live="polite"></div>
    <input class="inp" type="search" data-cari placeholder="Cari nama" aria-label="Cari nama" value="${cari}"><div class="list" id="daftar">${isi()}</div></section>`;

  async function formulir(p) {
    const orang = kategori === 'orang';
    const hasil = await dialog(`${p ? 'Ubah' : 'Tambah'} ${orang ? 'perorangan' : 'perusahaan'}`, {
      tombol: 'Simpan',
      isian: [
        ...(orang ? [{ nama: 'jenis', label: 'Jenis', jenis: 'select', opsi: Object.entries(JENIS), nilai: p?.jenis ?? 'perorangan' }] : []),
        ...BIDANG[kategori].map(([nama, label, wajib]) => ({ nama, label, wajib, nilai: p?.[nama] })),
      ],
    });
    if (!hasil) return;
    /* Isian yang tidak ada di formulir ini dipertahankan. */
    const data = { jenis: orang ? undefined : 'penyedia', ...Object.fromEntries(Object.entries(hasil).map(([k, v]) => [k, v.trim() || null])) };
    if (!orang) data.jenis = 'penyedia';
    await (p ? kirim(`penerima/${p.id}`, data, 'PUT') : kirim('penerima', data));
    toast('Tersimpan.');
    ctx.muat();
  }

  const kirimBerkas = (pratinjau) => {
    const data = new FormData();
    data.append('berkas', berkas);
    data.append('kategori', kategori);
    if (pratinjau) data.append('pratinjau', '1');
    return kirim('penerima/impor', data);
  };

  const tampilkanPratinjau = baris => {
    const hitung = s => baris.filter(b => b.status === s).length;
    const salah = hitung('salah');
    const ubah = hitung('baru') + hitung('berubah');
    $('pratinjau').innerHTML = h`<div class="alert ${salah ? 'warn' : 'info'}"><b>${berkas.name}</b>: ${hitung('baru')} baru, ${hitung('berubah')} diperbarui, ${hitung('tetap')} sama, ${salah} perlu diperbaiki.${salah ? ' Perbaiki berkasnya lalu unggah lagi; belum ada yang disimpan.' : ''}</div>
      <div class="scroll bing"><table class="tbl"><thead><tr><th>Baris</th><th class="ur">Nama</th><th>Rekening</th><th>Status</th></tr></thead><tbody>
      ${baris.map(b => h`<tr><td>${b.baris}</td><td class="ur">${b.nama}${b.pesan ? h`<small class="merah">${b.pesan}</small>` : ''}</td><td>${b.keterangan}</td><td><span class="chip ${STATUS[b.status][1]}">${STATUS[b.status][0]}</span></td></tr>`)}</tbody></table></div>
      <div class="aksi"><button type="button" class="btn ghost" data-aksi="batal">Batal</button>${!salah && ubah ? h`<button type="button" class="btn" data-aksi="simpan-impor">Simpan ${ubah} data</button>` : ''}</div>`.s;
  };

  const cariId = el => daftar.find(p => p.id === Number(el.dataset.id));

  return {
    html,
    siap: wadah => wadah.querySelector('[data-cari]').addEventListener('input', e => { cari = e.target.value; $('daftar').innerHTML = isi().s; }),
    aksi: {
      kategori: el => { kategori = el.dataset.k; cari = ''; ctx.muat(); },
      tambah: () => formulir(null),
      ubah: el => formulir(cariId(el)),
      template: () => { location.href = `/api/penerima/template?kategori=${kategori}`; },
      unggah: async () => {
        const pilihan = await pilihBerkas('.xlsx');
        if (!pilihan) return;
        berkas = pilihan;
        $('pratinjau').innerHTML = h`<p class="hint">Membaca ${berkas.name}…</p>`.s;
        try {
          tampilkanPratinjau(await kirimBerkas(true));
        } catch (e) {
          $('pratinjau').innerHTML = '';
          throw e;
        }
      },
      batal: () => { berkas = null; $('pratinjau').innerHTML = ''; },
      'simpan-impor': async () => {
        await kirimBerkas(false);
        toast('Data penerima tersimpan.');
        ctx.muat();
      },
      hapus: async el => {
        const p = cariId(el);
        if (!await dialog('Hapus penerima?', { pesan: p.nama, tombol: 'Hapus' })) return;
        await kirim(`penerima/${p.id}`, {}, 'DELETE');
        toast('Dihapus.');
        ctx.muat();
      },
    },
  };
}
