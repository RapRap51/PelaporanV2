/* Alat tampilan. Semua HTML disusun lewat h``, yang meng-escape setiap isian secara otomatis. */
class Aman {
  constructor(s) { this.s = s; }
  toString() { return this.s; }
}

export const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const satu = v => v instanceof Aman ? v.s : Array.isArray(v) ? v.map(satu).join('') : (v === false || v === null || v === undefined) ? '' : esc(v);

export const h = (teks, ...nilai) => new Aman(teks.reduce((hasil, s, i) => hasil + satu(nilai[i - 1]) + s));

export const $ = id => document.getElementById(id);

export const rp = n => (n < 0 ? '-Rp' : 'Rp') + Math.abs(Number(n) || 0).toLocaleString('id-ID');

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
export const NAMA_BULAN = BULAN;

/* Tanggal dari server: "2027-03-12" atau ISO dengan jam. */
export function tgl(iso) {
  if (!iso) return '-';
  const d = new Date(/^\d{4}-\d{2}-\d{2}$/.test(iso) ? iso + 'T00:00:00' : iso);
  return `${d.getDate()} ${BULAN[d.getMonth()]} ${d.getFullYear()}`;
}
/* Tanggal beserta jam, untuk riwayat. */
export function waktu(iso) {
  const d = new Date(String(iso).replace(' ', 'T'));
  const dua = n => String(n).padStart(2, '0');
  return `${tgl(String(iso).replace(' ', 'T'))}, ${dua(d.getHours())}.${dua(d.getMinutes())}`;
}
/* Pemilih berkas berbahasa Indonesia; nama berkas diisi oleh app.js. */
export const berkasIsian = (id, nama, terima) => h`<label class="pilih-berkas"><input id="${id}" name="${nama}" type="file" accept="${terima}" required data-berkas><span class="btn ghost">Pilih berkas</span><span data-nama>Belum ada berkas</span></label>`;
export const isoTanggal = iso => {
  if (!iso) return '';
  if (/^\d{4}-\d{2}-\d{2}$/.test(iso)) return iso;
  const d = new Date(iso);
  return [d.getFullYear(), String(d.getMonth() + 1).padStart(2, '0'), String(d.getDate()).padStart(2, '0')].join('-');
};

export const STATUS = {
  draf: ['Draf', ''], diajukan: ['Diajukan', 'warn'], dikembalikan: ['Dikembalikan', 'bad'], terverifikasi: ['Terverifikasi', 'warn'],
  draft_bku: ['Draft BKU', 'acc'], terkirim: ['Terkirim', 'acc'], selesai: ['Selesai', 'ok'], batal: ['Batal', 'bad'],
};
export const chip = s => h`<span class="chip ${STATUS[s]?.[1]}">${STATUS[s]?.[0] ?? s}</span>`;

export const POSISI = { pelaksana: 'Pelaksana', keuangan: 'Pengelola Keuangan', ketua_tim: 'Ketua Tim' };

export const opsi = (daftar, terpilih, kosong) => h`${kosong !== undefined ? h`<option value="">${kosong}</option>` : ''}${daftar.map(([k, l]) => h`<option value="${k}" ${String(k) === String(terpilih ?? '') ? 'selected' : ''}>${l}</option>`)}`;

export function toast(pesan) {
  const t = $('toast');
  t.textContent = pesan;
  t.classList.add('on');
  clearTimeout(t._h);
  t._h = setTimeout(() => t.classList.remove('on'), 4000);
}

export const kunciHalaman = ya => document.querySelectorAll('header.brand, #app, footer').forEach(el => { el.inert = ya; });

/* dialog() mengembalikan objek berisi isian, atau null bila dibatalkan. */
export function dialog(judul, { pesan = '', isian = [], tombol = 'Ya, lanjutkan', tutupSaja = false } = {}) {
  return new Promise(selesai => {
    const latar = $('dlg'), f = $('dlgf');
    const bidang = (x, i) => {
      const id = 'dl' + i;
      const wajib = x.wajib ? 'required' : '';
      if (x.jenis === 'checkbox') return h`<label class="cek fld"><input type="checkbox" id="${id}" name="${x.nama}" ${x.nilai ? 'checked' : ''}><span>${x.label}</span></label>`;
      const kontrol = x.jenis === 'select' ? h`<select class="inp" id="${id}" name="${x.nama}" ${wajib}>${opsi(x.opsi, x.nilai, x.kosong)}</select>`
        : x.jenis === 'textarea' ? h`<textarea class="inp" id="${id}" name="${x.nama}" ${wajib} maxlength="${x.maks ?? 500}">${x.nilai}</textarea>`
        : h`<input class="inp" id="${id}" name="${x.nama}" type="${x.jenis ?? 'text'}" value="${x.nilai}" ${wajib}>`;
      return h`<div class="fld"><label for="${id}">${x.label}</label>${kontrol}</div>`;
    };
    f.classList.toggle('panjang', isian.length > 6);
    f.innerHTML = h`<div class="dlg-kepala"><h3>${judul}</h3>${tutupSaja ? '' : h`<button type="button" class="titik" data-batal aria-label="Tutup">×</button>`}</div><div class="dlg-isi">${pesan ? h`<p>${pesan}</p>` : ''}${isian.map(bidang)}</div><div class="aksi">${tutupSaja ? '' : h`<button type="button" class="btn ghost" value="batal">Batal</button>`}<button type="submit" class="btn">${tombol}</button></div>`.s;
    latar.classList.add('on');
    /* Halaman di belakang dimatikan, agar fokus dan ketikan tidak sampai ke sana. */
    const asal = document.activeElement;
    kunciHalaman(true);
    (f.querySelector('input,textarea,select') ?? f.querySelector('button[type=submit]')).focus();
    const tekan = e => { if (e.key === 'Escape') tutup(null); };
    const tutup = v => {
      latar.classList.remove('on');
      f.onsubmit = null;
      f.innerHTML = '';
      document.removeEventListener('keydown', tekan);
      kunciHalaman(false);
      asal?.focus?.();
      selesai(v);
    };
    document.addEventListener('keydown', tekan);
    f.querySelectorAll('button[value=batal], button[data-batal]').forEach(b => b.addEventListener('click', () => tutup(null)));
    f.onsubmit = e => {
      e.preventDefault();
      const hasil = {};
      for (const x of isian) {
        const el = f.elements[x.nama];
        hasil[x.nama] = x.jenis === 'checkbox' ? el.checked : el.value;
      }
      tutup(hasil);
    };
  });
}
