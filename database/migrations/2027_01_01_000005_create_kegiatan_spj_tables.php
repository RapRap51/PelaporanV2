<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kegiatan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tim_id')->constrained('tim');
            $t->foreignId('pembuat_id')->constrained('users');
            $t->smallInteger('tahun');
            $t->string('jenis', 20);
            $t->string('judul', 255);
            $t->date('tgl_mulai');
            $t->date('tgl_selesai');
            $t->boolean('mendesak')->default(false);
            $t->text('alasan')->nullable();
            $t->foreignUuid('dasar_berkas_id')->nullable()->constrained('berkas');
            $t->timestamp('ditutup_at')->nullable();
            $t->timestamps();
        });

        Schema::create('kegiatan_estimasi', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kegiatan_id')->constrained('kegiatan')->cascadeOnDelete();
            $t->foreignId('rekening_id')->constrained('rekening');
            $t->bigInteger('estimasi');
            $t->unique(['kegiatan_id', 'rekening_id']);
        });

        Schema::create('spj', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kegiatan_id')->constrained('kegiatan');
            $t->foreignId('rekening_id')->constrained('rekening');
            $t->foreignId('jenis_belanja_id')->constrained('jenis_belanja');
            $t->foreignId('pemilik_id')->constrained('users');
            $t->foreignId('penerima_id')->nullable()->constrained('penerima');
            $t->string('uraian', 1000);
            $t->jsonb('rincian')->nullable();
            $t->bigInteger('nominal');
            $t->string('bayar', 10);
            $t->string('metode', 2);
            $t->boolean('epurch')->default(false);
            $t->date('tgl_lunas')->nullable();
            $t->string('status', 20)->default('draf')->index();
            $t->timestamp('dikirim_at')->nullable();
            $t->timestamps();
        });
        DB::statement('alter table spj add constraint spj_nominal_positif check (nominal > 0)');

        Schema::create('spj_dokumen', function (Blueprint $t) {
            $t->foreignId('spj_id')->constrained('spj')->cascadeOnDelete();
            $t->foreignId('checklist_id')->constrained('checklist');
            $t->foreignUuid('berkas_id')->nullable()->constrained('berkas');
            $t->boolean('fisik')->default(false);
            $t->string('catatan', 500)->default('');
            $t->primary(['spj_id', 'checklist_id']);
        });

        Schema::create('riwayat', function (Blueprint $t) {
            $t->id();
            $t->foreignId('spj_id')->constrained('spj')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained();
            $t->string('aksi', 20);
            $t->string('catatan', 1000)->default('');
            $t->jsonb('perubahan')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['riwayat', 'spj_dokumen', 'spj', 'kegiatan_estimasi', 'kegiatan'] as $tabel) {
            Schema::dropIfExists($tabel);
        }
    }
};