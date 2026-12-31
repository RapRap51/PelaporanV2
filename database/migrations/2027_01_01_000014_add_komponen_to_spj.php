<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spj', fn (Blueprint $t) => $t->jsonb('komponen')->nullable());
    }

    public function down(): void
    {
        Schema::table('spj', fn (Blueprint $t) => $t->dropColumn('komponen'));
    }
};
