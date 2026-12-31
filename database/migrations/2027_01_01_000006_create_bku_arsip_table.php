<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bku_arsip', function (Blueprint $t) {
            $t->id();
            $t->smallInteger('tahun');
            $t->integer('baris');
            $t->jsonb('data');
            $t->unique(['tahun', 'baris']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bku_arsip');
    }
};