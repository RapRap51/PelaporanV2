<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jenis_belanja', function (Blueprint $t) {
            $t->string('templat_uraian', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('jenis_belanja', fn (Blueprint $t) => $t->dropColumn('templat_uraian'));
    }
};