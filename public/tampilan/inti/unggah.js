/* Unggah berkas. Gambar dikecilkan sampai di bawah batas (cara yang sama dengan sistem lama). */
import { kirim, Galat } from './api.js';

export const MAKS = 300 * 1024;

async function kecilkan(berkas) {
  const url = URL.createObjectURL(berkas);
  const gambar = new Image();
  try {
    await new Promise((ok, gagal) => {
      gambar.onload = ok;
      gambar.onerror = () => gagal(new Galat('Gambar tidak dapat dibaca.'));
      gambar.src = url;
    });
    let sisi = 1600, mutu = 0.82, hasil = berkas;
    for (let i = 0; i < 9; i++) {
      const z = Math.min(1, sisi / Math.max(gambar.width, gambar.height));
      const kanvas = document.createElement('canvas');
      kanvas.width = gambar.width * z;
      kanvas.height = gambar.height * z;
      const g = kanvas.getContext('2d');
      g.fillStyle = '#fff';
      g.fillRect(0, 0, kanvas.width, kanvas.height);
      g.drawImage(gambar, 0, 0, kanvas.width, kanvas.height);
      hasil = await new Promise(ok => kanvas.toBlob(ok, 'image/jpeg', mutu));
      if (hasil.size <= MAKS) break;
      sisi *= 0.82;
      mutu = Math.max(0.5, mutu - 0.06);
    }
    return hasil;
  } finally {
    URL.revokeObjectURL(url);
  }
}

export async function unggah(berkas) {
  let nama = berkas.name || 'berkas';
  if (berkas.size > MAKS) {
    if (!/^image\//.test(berkas.type)) {
      throw new Galat(`Berkas ${Math.round(berkas.size / 1024)} KB. Batasnya 300 KB; perkecil lalu unggah lagi.`);
    }
    berkas = await kecilkan(berkas);
    nama = nama.replace(/\.\w+$/, '') + '.jpg';
  }
  const data = new FormData();
  data.append('berkas', berkas, nama);
  return kirim('berkas', data);
}

/* Membuka pemilih berkas. Mengembalikan null bila dibatalkan. */
export function pilihBerkas(terima) {
  return new Promise(ok => {
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = terima;
    input.addEventListener('change', () => ok(input.files[0] ?? null));
    input.addEventListener('cancel', () => ok(null));
    input.click();
  });
}

export async function pilihDanUnggah(terima = 'image/*,application/pdf,.docx,.xlsx') {
  const berkas = await pilihBerkas(terima);
  return berkas ? unggah(berkas) : null;
}
