<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tim', function (Blueprint $t) {
            $t->id();
            $t->string('kode_sub', 20)->unique();
            $t->string('nama_sub', 160);
            $t->string('nama_tim', 60);
        });

        DB::table('tim')->insert([
            ['kode_sub' => '4.01.08.1.02.0001', 'nama_sub' => 'Analisis Capaian Kinerja Pembangunan Daerah', 'nama_tim' => 'Analisis'],
            ['kode_sub' => '4.01.08.1.02.0002', 'nama_sub' => 'Pelaporan Pelaksanaan Pembangunan Daerah', 'nama_tim' => 'Pelaporan'],
            ['kode_sub' => '4.01.08.1.02.0003', 'nama_sub' => 'Fasilitasi Perumusan Kebijakan Teknis Pembangunan Daerah', 'nama_tim' => 'Kebijakan'],
        ]);

        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('tim_id')->nullable()->constrained('tim');
        });

        Schema::create('user_fungsi', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('fungsi', 20);
            $t->primary(['user_id', 'fungsi']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_fungsi');
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('tim_id'));
        Schema::dropIfExists('tim');
    }
};