import { ambil, kirim } from '../inti/api.js';
import { h, toast, dialog } from '../inti/ui.js';

const FUNGSI = { pelaksana: 'Pelaksana', koordinator: 'Koordinator', ketua_tim: 'Ketua Tim', keuangan: 'Pengelola Keuangan', ppkom: 'PPKom', admin: 'Admin' };

export default async function akun(_, ctx) {
  const [daftar, tim] = await Promise.all([ambil('pengguna'), ambil('tim')]);
  const namaTim = id => tim.find(t => t.id === id)?.nama_tim ?? 'tanpa tim';

  const html = h`<div class="ttl"><div class="grow"><h1>Akun</h1><p>Kata sandi sementara hanya ditampilkan satu kali.</p></div><div class="menu"><button class="btn" data-aksi="tambah">+ Akun</button></div></div>
  <section class="card"><div class="list">${daftar.map(u => h`<div class="it"><span class="grow"><b>${u.nama}</b><small>${u.username} • ${namaTim(u.tim_id)} • ${u.fungsi.map(f => FUNGSI[f]).join(', ')}</small></span>
    ${u.aktif ? '' : h`<span class="chip bad">Nonaktif</span>`}<button class="btn ghost kecil" data-aksi="ubah" data-id="${u.id}">Ubah</button><button class="btn ghost kecil" data-aksi="sandi" data-id="${u.id}">Kata sandi sementara</button></div>`)}</div></section>`;

  const isianUmum = u => [
    { nama: 'tim_id', label: 'Tim', jenis: 'select', opsi: tim.map(t => [t.id, t.nama_tim]), nilai: u?.tim_id, kosong: 'Tanpa tim' },
    ...Object.entries(FUNGSI).filter(([k]) => k !== 'pelaksana').map(([k, l]) => ({ nama: `f_${k}`, label: l, jenis: 'checkbox', nilai: u?.fungsi.includes(k) })),
  ];
  const isianPegawai = u => [
    { nama: 'pangkat', label: 'Pangkat', nilai: u?.pangkat }, { nama: 'golongan', label: 'Golongan (mis. III/a)', nilai: u?.golongan }, { nama: 'jabatan', label: 'Jabatan', nilai: u?.jabatan },
    { nama: 'tingkat', label: 'Tingkat biaya perjalanan', jenis: 'select', opsi: ['A', 'B', 'C', 'D'].map(x => [x, x]), nilai: u?.tingkat, kosong: 'Belum diisi' },
  ];
  const ambilPegawai = x => Object.fromEntries(['pangkat', 'golongan', 'jabatan', 'tingkat'].map(k => [k, x[k] || null]));
  const ambilFungsi = hasil => Object.keys(FUNGSI).filter(k => hasil[`f_${k}`]);

  const tampilkanSandi = async u => {
    const { sandi } = await kirim(`pengguna/${u.id}/sandi-sementara`);
    await dialog('Kata sandi sementara', { pesan: `${u.username}: ${sandi}\n\nCatat sekarang; tidak bisa dilihat lagi. Pemilik akun wajib menggantinya saat masuk.`, tombol: 'Sudah dicatat', tutupSaja: true });
  };
  const cari = el => daftar.find(u => u.id === Number(el.dataset.id));

  return {
    html,
    aksi: {
      tambah: async () => {
        const hasil = await dialog('Tambah akun', {
          tombol: 'Simpan',
          isian: [
            { nama: 'nama', label: 'Nama lengkap', wajib: true },
            { nama: 'username', label: 'Nama pengguna (huruf kecil, angka, titik)', wajib: true },
            { nama: 'nip', label: 'NIP' },
            ...isianUmum(null),
          ],
        });
        if (!hasil) return;
        const u = await kirim('pengguna', { nama: hasil.nama, username: hasil.username, nip: hasil.nip || null, tim_id: Number(hasil.tim_id) || null, fungsi: ambilFungsi(hasil) });
        await tampilkanSandi(u);
        ctx.muat();
      },
      ubah: async el => {
        const u = cari(el);
        const hasil = await dialog(u.nama, { tombol: 'Simpan', isian: [...isianUmum(u), ...isianPegawai(u), { nama: 'aktif', label: 'Akun aktif', jenis: 'checkbox', nilai: u.aktif }] });
        if (!hasil) return;
        await kirim(`pengguna/${u.id}`, { tim_id: Number(hasil.tim_id) || null, fungsi: ambilFungsi(hasil), aktif: hasil.aktif, ...ambilPegawai(hasil) }, 'PUT');
        toast('Tersimpan.');
        ctx.muat();
      },
      sandi: async el => {
        const u = cari(el);
        if (!await dialog('Buat kata sandi sementara?', { pesan: `Kata sandi ${u.username} yang lama tidak berlaku lagi.` })) return;
        await tampilkanSandi(u);
      },
    },
  };
}
