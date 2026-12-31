<?php

use App\Http\Controllers\AksiSpjController;
use App\Http\Controllers\BerkasController;
use App\Http\Controllers\BerkasFisikController;
use App\Http\Controllers\TimController;
use App\Http\Controllers\ChecklistController;
use App\Http\Controllers\DasborController;
use App\Http\Controllers\DraftBkuController;
use App\Http\Controllers\ImporBkuController;
use App\Http\Controllers\JenisBelanjaController;
use App\Http\Controllers\KegiatanController;
use App\Http\Controllers\KuitansiController;
use App\Http\Controllers\PenerimaController;
use App\Http\Controllers\PenggunaController;
use App\Http\Controllers\PeringatanController;
use App\Http\Controllers\PerjadinController;
use App\Http\Controllers\RakController;
use App\Http\Controllers\RekeningController;
use App\Http\Controllers\SesiController;
use App\Http\Controllers\SpjController;
use App\Http\Controllers\TarifController;
use Illuminate\Support\Facades\Route;

// Id yang bukan angka (atau bukan UUID untuk berkas) dijawab 404, bukan galat server.
foreach (['spj', 'kegiatan', 'jenis', 'penerima', 'checklist', 'rekening', 'pengguna', 'perjadin'] as $nama) {
    Route::pattern($nama, '[0-9]{1,18}');
}
Route::pattern('berkas', '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');

Route::get('/', fn () => response()->view('app')->header(
    'Content-Security-Policy',
    "default-src 'self'; img-src 'self' blob: data:; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'",
));

Route::prefix('api')->group(function () {
    Route::post('masuk', [SesiController::class, 'masuk']);

    Route::middleware(['auth', 'akun.aktif', 'auth.session'])->group(function () {
        Route::post('keluar', [SesiController::class, 'keluar']);
        Route::post('sandi', [SesiController::class, 'sandi']);

        Route::middleware('sandi.baru')->group(function () {
            Route::get('saya', [SesiController::class, 'saya']);

            Route::post('spj/{spj}/aksi', AksiSpjController::class);
            Route::post('spj/{spj}/berkas-fisik', BerkasFisikController::class);
            Route::get('tim', TimController::class);
            Route::get('spj/{spj}/kuitansi', [KuitansiController::class, 'show']);
            Route::get('pengaturan/kuitansi', [KuitansiController::class, 'pejabat']);
            Route::put('pengaturan/kuitansi', [KuitansiController::class, 'simpanPejabat'])->middleware('fungsi:admin');
            Route::get('arsip-bku', [ImporBkuController::class, 'index']);
            Route::post('arsip-bku', [ImporBkuController::class, 'store'])->middleware('fungsi:admin');
            Route::get('draft-bku', [DraftBkuController::class, 'index']);
            Route::post('draft-bku/unduh', [DraftBkuController::class, 'unduh']);
            Route::post('draft-bku/kirim', [DraftBkuController::class, 'kirim'])->middleware('fungsi:keuangan');
            Route::get('spj', [SpjController::class, 'index']);
            Route::get('spj/{spj}', [SpjController::class, 'show']);
            Route::post('spj', [SpjController::class, 'store']);
            Route::put('spj/{spj}', [SpjController::class, 'update']);
            Route::put('spj/{spj}/dokumen/{checklist}', [SpjController::class, 'dokumen']);

            Route::get('pengaturan/perjadin', [TarifController::class, 'show']);
            Route::put('pengaturan/perjadin', [TarifController::class, 'update'])->middleware('fungsi:admin,koordinator');
            Route::get('perjadin/pegawai', [PerjadinController::class, 'pegawai']);
            Route::post('perjadin/hitung', [PerjadinController::class, 'hitung']);
            Route::get('perjadin', [PerjadinController::class, 'index']);
            Route::post('perjadin', [PerjadinController::class, 'store']);
            Route::get('perjadin/{perjadin}', [PerjadinController::class, 'show']);
            Route::put('perjadin/{perjadin}', [PerjadinController::class, 'update']);
            Route::post('perjadin/{perjadin}/spj', [PerjadinController::class, 'spj']);
            Route::get('perjadin/{perjadin}/dokumen', [PerjadinController::class, 'dokumen']);
            Route::get('dasbor', DasborController::class);
            Route::get('peringatan', PeringatanController::class);
            Route::get('monitoring', [PeringatanController::class, 'pegawai'])->middleware('fungsi:koordinator,ketua_tim');
            Route::get('kegiatan', [KegiatanController::class, 'index']);
            Route::get('kegiatan/{kegiatan}', [KegiatanController::class, 'show']);
            Route::post('kegiatan', [KegiatanController::class, 'store']);
            Route::post('kegiatan/{kegiatan}/tutup', [KegiatanController::class, 'tutup']);

            Route::post('berkas', [BerkasController::class, 'store']);
            Route::get('berkas/{berkas}', [BerkasController::class, 'show']);

            Route::get('jenis', [JenisBelanjaController::class, 'index']);
            Route::put('jenis/{jenis}', [JenisBelanjaController::class, 'update'])->middleware('fungsi:koordinator');
            Route::get('penerima', [PenerimaController::class, 'index']);
            Route::get('checklist', [ChecklistController::class, 'index']);
            Route::middleware('fungsi:admin,koordinator')->group(function () {
                Route::get('penerima/template', [PenerimaController::class, 'template']);
                Route::post('penerima/impor', [PenerimaController::class, 'impor']);
                Route::post('penerima', [PenerimaController::class, 'store']);
                Route::put('penerima/{penerima}', [PenerimaController::class, 'update']);
                Route::delete('penerima/{penerima}', [PenerimaController::class, 'destroy']);
                Route::post('checklist', [ChecklistController::class, 'store']);
                Route::put('checklist/{checklist}', [ChecklistController::class, 'update']);
                Route::delete('checklist/{checklist}', [ChecklistController::class, 'destroy']);
            });

            Route::get('rak', [RakController::class, 'index']);
            Route::get('rak/capaian', [RakController::class, 'capaian']);
            Route::middleware('fungsi:admin,koordinator')->group(function () {
                Route::get('rak/template', [RakController::class, 'template']);
                Route::post('rak/impor', [RakController::class, 'impor']);
                Route::put('rak/{rekening}', [RakController::class, 'update']);
            });

            Route::get('rekening', [RekeningController::class, 'index']);
            Route::get('rekening/{rekening}/riwayat', [RekeningController::class, 'riwayat']);
            Route::middleware('fungsi:admin,koordinator')->group(function () {
                Route::get('anggaran/template', [RekeningController::class, 'template']);
                Route::post('anggaran/impor', [RekeningController::class, 'impor']);
                Route::post('rekening', [RekeningController::class, 'store']);
                Route::put('rekening/{rekening}', [RekeningController::class, 'update']);
            });

            Route::get('pengguna', [PenggunaController::class, 'index'])->middleware('fungsi:admin,koordinator');
            Route::middleware('fungsi:admin')->group(function () {
                Route::post('pengguna', [PenggunaController::class, 'store']);
                Route::put('pengguna/{pengguna}', [PenggunaController::class, 'update']);
                Route::post('pengguna/{pengguna}/sandi-sementara', [PenggunaController::class, 'sandiSementara']);
            });
        });
    });
});