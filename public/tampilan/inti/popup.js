/* Pop up bertahap. Tahap terakhir "Tinjau" dibuat otomatis dari ringkasan(). */
import { h, $, toast, dialog, kunciHalaman } from './ui.js';

export function bukaPopup({ judul, keterangan, langkah, ringkasan, simpan, siap, klik, lebar = false }) {
  const latar = $('popup');
  if (latar.classList.contains('on')) return;
  const nama = [...langkah.map(l => l.nama), 'Tinjau'];
  latar.innerHTML = h`<form class="pop ${lebar ? 'lebar' : ''}" role="dialog" aria-modal="true" aria-label="${judul}" novalidate>
    <header><div><h2>${judul}</h2><p>${keterangan}</p></div><button type="button" class="titik" data-p="tutup" aria-label="Tutup">×</button></header>
    <ol class="alur"></ol>
    <div class="pop-isi">${langkah.map((l, i) => h`<section data-tahap="${i}">${l.isi}</section>`)}<section data-tahap="${langkah.length}"></section></div>
    <div class="pop-kaki"><button type="button" class="btn ghost" data-p="kembali">Kembali</button><button type="submit" class="btn"></button></div></form>`.s;

  const form = latar.querySelector('form');
  const bagian = i => form.querySelector(`[data-tahap="${i}"]`);
  const lanjut = form.querySelector('button[type=submit]');
  let kini = 0, kotor = false, sibuk = false;
  const asal = document.activeElement;

  const gambar = () => {
    form.querySelector('.alur').innerHTML = h`${nama.map((n, i) => h`<li class="${i < kini ? 'lalu' : i === kini ? 'kini' : ''}" ${i === kini ? 'aria-current="step"' : ''}><i>${i < kini ? '✓' : i + 1}</i>${n}</li>`)}`.s;
    nama.forEach((_, i) => { bagian(i).hidden = i !== kini; });
    form.querySelector('[data-p=kembali]').hidden = kini === 0;
    lanjut.textContent = kini === nama.length - 1 ? 'Simpan' : 'Lanjutkan';
    form.querySelector('.pop-isi').scrollTop = 0;
  };

  const tutup = () => {
    latar.classList.remove('on');
    latar.innerHTML = '';
    document.removeEventListener('keydown', tekan);
    removeEventListener('hashchange', tutup);
    kunciHalaman(false);
    asal?.focus?.();
  };
  /* Isian yang sudah diketik tidak boleh hilang karena salah ketuk. */
  const mintaTutup = async () => {
    if (!kotor) return tutup();
    latar.inert = true;
    const ya = await dialog('Tutup formulir?', { pesan: 'Isian yang belum disimpan akan hilang.', tombol: 'Tutup' });
    latar.inert = false;
    if (ya) tutup(); else kunciHalaman(true);
  };
  const tekan = e => { if (e.key === 'Escape' && !$('dlg').classList.contains('on')) mintaTutup(); };

  /* Hanya isian yang terlihat pada tahap ini yang diperiksa. */
  const sah = () => {
    const salah = [...bagian(kini).querySelectorAll('input,select,textarea')]
      .find(el => !el.disabled && !el.closest('[data-tahap] [hidden]') && !el.checkValidity());
    if (salah) { salah.closest('details')?.setAttribute('open', ''); salah.reportValidity(); }
    return !salah;
  };

  form.addEventListener('input', () => { kotor = true; });
  form.addEventListener('change', () => { kotor = true; });
  form.addEventListener('click', e => {
    const p = e.target.closest('[data-p]');
    if (!p) return;
    if (p.dataset.p === 'tutup') mintaTutup();
    else if (p.dataset.p === 'kembali') { kini--; gambar(); }
    else klik?.(p, form);
  });
  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (sibuk || !sah()) return;
    sibuk = true;
    lanjut.disabled = true;
    try {
      if (kini === nama.length - 1) {
        await simpan(new FormData(form), form);
        kotor = false;
        tutup();
        return;
      }
      await langkah[kini].periksa?.(form);
      kini++;
      if (kini === nama.length - 1) bagian(kini).innerHTML = (await ringkasan(form)).s;
      gambar();
    } catch (err) {
      toast(err.message);
    } finally {
      sibuk = false;
      lanjut.disabled = false;
    }
  });

  document.addEventListener('keydown', tekan);
  addEventListener('hashchange', tutup);
  latar.classList.add('on');
  kunciHalaman(true);
  gambar();
  siap?.(form);
  form.querySelector('.pop-isi input, .pop-isi select, .pop-isi textarea')?.focus();
}

/* Awalan nama kegiatan per jenis: terisi otomatis, pengguna tinggal melengkapi. */
export const TEMPLAT = {
  rapat: 'Rapat Koordinasi tentang ',
  pengadaan: 'Pengadaan Barang untuk ',
  rutin: 'Kegiatan Rutin ',
  perjadin: 'Perjalanan dinas dalam rangka ',
};

/* Mengembalikan pengatur templat. Ketikan sendiri tidak pernah ditimpa; awalan saja belum dianggap terisi. */
export function pasangTemplat(isian) {
  const awalan = () => Object.values(TEMPLAT).some(t => t.trim() === isian.value.trim());
  const periksa = () => isian.setCustomValidity(awalan() ? 'Lengkapi nama setelah awalannya.' : '');
  isian.addEventListener('input', periksa);
  return jenis => {
    if (!isian.value.trim() || awalan()) isian.value = TEMPLAT[jenis] ?? '';
    periksa();
  };
}