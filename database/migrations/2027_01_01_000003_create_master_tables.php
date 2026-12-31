<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jenis_belanja', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 30)->unique();
            $t->string('nama', 120);
            $t->string('grup', 20);
            $t->foreignId('verifikator_id')->nullable()->constrained('users');
        });

        Schema::create('checklist', function (Blueprint $t) {
            $t->id();
            $t->string('grup', 20);
            $t->string('kode', 40);
            $t->string('nama', 160);
            $t->string('syarat', 40)->default('');
            $t->unique(['grup', 'kode']);
        });

        Schema::create('penerima', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 160);
            $t->string('jenis', 20);
            $t->string('nip', 30)->nullable();
            $t->string('nik', 30)->nullable();
            $t->string('npwp', 30)->nullable();
            $t->string('bank', 60)->nullable();
            $t->string('no_rekening', 40)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penerima');
        Schema::dropIfExists('checklist');
        Schema::dropIfExists('jenis_belanja');
    }
};