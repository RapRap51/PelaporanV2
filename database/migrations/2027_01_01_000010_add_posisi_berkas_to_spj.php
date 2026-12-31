<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spj', function (Blueprint $t) {
            $t->string('posisi_berkas', 20)->default('pelaksana'); // siapa yang memegang berkas fisik
        });
    }

    public function down(): void
    {
        Schema::table('spj', fn (Blueprint $t) => $t->dropColumn('posisi_berkas'));
    }
};