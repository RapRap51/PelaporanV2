<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penerima', function (Blueprint $t) {
            foreach (['jabatan' => 160, 'instansi' => 160, 'pangkat' => 60, 'telp' => 30, 'nama_rekening' => 160, 'cabang' => 80, 'nama_kontak' => 160] as $kolom => $panjang) {
                $t->string($kolom, $panjang)->nullable();
            }
        });
        Schema::table('spj', function (Blueprint $t) {
            $t->timestamp('diunduh_at')->nullable();
            $t->foreignId('diunduh_oleh')->nullable()->constrained('users');
            // Riwayat terakhir saat diunduh; pengembalian sesudahnya berarti berkas Bendahara sudah usang.
            $t->unsignedBigInteger('diunduh_riwayat_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('spj', function (Blueprint $t) {
            $t->dropConstrainedForeignId('diunduh_oleh');
            $t->dropColumn(['diunduh_at', 'diunduh_riwayat_id']);
        });
        Schema::table('penerima', fn (Blueprint $t) => $t->dropColumn(['jabatan', 'instansi', 'pangkat', 'telp', 'nama_rekening', 'cabang', 'nama_kontak']));
    }
};
