<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('pangkat', 60)->nullable();
            $t->string('golongan', 10)->nullable();
            $t->string('jabatan', 160)->nullable();
            $t->char('tingkat', 1)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['pangkat', 'golongan', 'jabatan', 'tingkat']));
    }
};
