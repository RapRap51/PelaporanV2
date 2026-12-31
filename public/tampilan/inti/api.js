/* Sambungan ke server: sesi + CSRF Laravel. */
export class Galat extends Error {
  constructor(pesan, kode) {
    super(pesan);
    this.kode = kode;
  }
}

let saatHarusMasuk = () => {};
let saatHarusGantiSandi = () => {};
export function pasangPenangan(masuk, gantiSandi) {
  saatHarusMasuk = masuk;
  saatHarusGantiSandi = gantiSandi;
}

const token = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');

async function panggil(alamat, metode, isi, ulang = false) {
  const formulir = isi instanceof FormData;
  const kepala = { Accept: 'application/json' };
  if (metode !== 'GET') kepala['X-XSRF-TOKEN'] = token();
  if (isi !== undefined && !formulir) kepala['Content-Type'] = 'application/json';

  let r;
  try {
    r = await fetch('/api/' + alamat, { method: metode, headers: kepala, credentials: 'same-origin', body: isi === undefined ? undefined : formulir ? isi : JSON.stringify(isi) });
  } catch {
    throw new Galat('Server tidak terjangkau. Periksa koneksi internet.', 0);
  }

  /* Token kedaluwarsa: ambil token baru sekali, lalu ulangi. */
  if (r.status === 419 && !ulang) {
    await fetch('/', { credentials: 'same-origin' });
    return panggil(alamat, metode, isi, true);
  }

  let data = null;
  try { data = await r.json(); } catch { /* jawaban kosong atau bukan JSON */ }
  if (r.ok) return data;

  if ((r.status === 401 && alamat !== 'masuk') || r.status === 419) saatHarusMasuk();
  if (r.status === 423) saatHarusGantiSandi();
  const rincian = data?.errors ? Object.values(data.errors).flat().slice(0, 3).join(' ') : '';
  throw new Galat(rincian || data?.message || `Permintaan gagal (${r.status}).`, r.status);
}

export const ambil = alamat => panggil(alamat, 'GET');
export const kirim = (alamat, isi = {}, metode = 'POST') => panggil(alamat, metode, isi);

/* Unduhan lewat POST (server menandai apa yang diunduh), lalu disimpan sebagai berkas. */
export async function unduh(alamat, isi, nama) {
  let r;
  try {
    r = await fetch('/api/' + alamat, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token() }, credentials: 'same-origin', body: JSON.stringify(isi) });
  } catch {
    throw new Galat('Server tidak terjangkau. Periksa koneksi internet.', 0);
  }
  if (!r.ok) {
    const data = await r.json().catch(() => null);
    if (r.status === 401 || r.status === 419) saatHarusMasuk();
    throw new Galat(data?.message || `Unduhan gagal (${r.status}).`, r.status);
  }
  const tautan = document.createElement('a');
  tautan.href = URL.createObjectURL(await r.blob());
  tautan.download = nama;
  tautan.click();
  setTimeout(() => URL.revokeObjectURL(tautan.href), 10000);
}