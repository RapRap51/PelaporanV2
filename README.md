# Sistem Informasi Realisasi Anggaran (`sikeu`)

Laravel 12 + PostgreSQL: anggaran, target bulanan, kegiatan, perjalanan dinas, SPJ, dan BKU.

## Mencoba dengan data contoh

Semua data contoh rekaan. Salin `.env.example` ke `.env`, buat database kosong `sikeu_demo`, isi `DB_DATABASE=sikeu_demo` dan `DB_PASSWORD`, lalu:

```bash
composer install
php artisan key:generate
php artisan migrate --seed --seeder=ContohSeeder
php artisan serve
```

Masuk dengan `demo.admin`, `demo.koordinator`, `demo.ketua`, `demo.keuangan`, atau `demo.pelaksana`.
Kata sandinya ada di `DemoSeeder::SANDI`. Pilih tahun 2026 di kanan atas.
Kata sandi itu terbuka untuk umum, jadi jangan pakai data contoh di server yang bisa diakses orang lain.

## Menyiapkan di komputer baru

PHP 8.3, Composer, PostgreSQL 15+. Salin `.env.example` ke `.env`, isi `DB_PASSWORD`, buat database `sikeu` dan `sikeu_test`.

```powershell
composer install
php artisan key:generate
php artisan migrate
```

## Isian awal (urutannya penting)

```powershell
# 1. Akun pegawai (tanpa kata sandi). --admin = username pengelola sistem.
php artisan sikeu:impor-pegawai "lokasi\berkas-pegawai.xlsx" --ppkom=username.ppkom --admin=username.admin

# 2. Jenis belanja, checklist, dan verifikator awal (sesudah akun ada)
php artisan db:seed

# 3. Pagu murni
php artisan sikeu:impor-anggaran "lokasi\rekap-SIPD-2027.xlsx" 2027

# 4. Kata sandi sementara admin; akun lain dibuatkan admin lewat API
php artisan sikeu:sandi-sementara username.admin
```

## Menguji

```powershell
php artisan test
```

## Jangan masuk git

`.env`, berkas pegawai, NIK, NPWP, rekening bank, dan `/data-pribadi/`. Unggahan disimpan di `storage/app/private`.