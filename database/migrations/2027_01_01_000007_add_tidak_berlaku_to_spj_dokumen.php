<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spj_dokumen', function (Blueprint $t) {
            $t->boolean('tidak_berlaku')->default(false); // alasannya disimpan di kolom catatan
        });
    }

    public function down(): void
    {
        Schema::table('spj_dokumen', fn (Blueprint $t) => $t->dropColumn('tidak_berlaku'));
    }
};