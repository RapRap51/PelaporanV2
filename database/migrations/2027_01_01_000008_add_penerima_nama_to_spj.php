<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spj', function (Blueprint $t) {
            $t->string('penerima_nama')->nullable(); // disalin saat diajukan
        });
        DB::statement("update spj set penerima_nama = (select nama from penerima where penerima.id = spj.penerima_id) where status not in ('draf', 'dikembalikan', 'batal')");
    }

    public function down(): void
    {
        Schema::table('spj', fn (Blueprint $t) => $t->dropColumn('penerima_nama'));
    }
};