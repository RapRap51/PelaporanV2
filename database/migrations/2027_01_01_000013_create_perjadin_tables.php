<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perjadin', function (Blueprint $t) {
            $t->id();
            $t->foreignId('kegiatan_id')->constrained('kegiatan');
            $t->foreignId('pembuat_id')->constrained('users');
            $t->foreignId('rekening_id')->constrained('rekening');
            $t->string('asal', 60);
            $t->string('tujuan', 60);
            $t->integer('jarak_km');
            $t->boolean('lebih_8_jam')->default(false);
            $t->date('tgl_berangkat');
            $t->date('tgl_kembali');
            $t->string('maksud', 500);
            $t->string('dasar', 500);
            $t->string('no_spt', 100)->nullable();
            $t->date('tgl_spt')->nullable();
            $t->string('kendaraan', 10);
            $t->string('bbm_jenis', 60)->nullable();
            $t->bigInteger('bbm_harga')->default(0);
            $t->bigInteger('tol')->default(0);
            $t->jsonb('tarif');
            $t->timestamps();
        });

        Schema::create('perjadin_peserta', function (Blueprint $t) {
            $t->id();
            $t->foreignId('perjadin_id')->constrained('perjadin')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users');
            $t->smallInteger('urut');
            $t->char('tingkat', 1);
            $t->boolean('menginap')->default(false);
            $t->bigInteger('hotel_harga')->default(0);
            $t->bigInteger('transport')->default(0);
            $t->jsonb('nyata')->nullable();
            $t->foreignId('spj_id')->nullable()->constrained('spj');
            $t->unique(['perjadin_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perjadin_peserta');
        Schema::dropIfExists('perjadin');
    }
};
