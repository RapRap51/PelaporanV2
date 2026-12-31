<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rekening', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tim_id')->constrained('tim');
            $t->smallInteger('tahun');
            $t->char('kode', 12);
            $t->string('kode_rka', 30);
            $t->string('nama', 255);
            $t->bigInteger('pagu_murni')->default(0);
            $t->bigInteger('pagu')->default(0);
            $t->timestamps();
            $t->unique(['tim_id', 'tahun', 'kode']);
        });

        Schema::create('anggaran_riwayat', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rekening_id')->constrained('rekening');
            $t->string('jenis', 10);
            $t->string('sumber', 10);
            $t->bigInteger('pagu_lama');
            $t->bigInteger('pagu_baru');
            $t->string('dasar', 255);
            $t->uuid('berkas_id')->nullable();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anggaran_riwayat');
        Schema::dropIfExists('rekening');
    }
};