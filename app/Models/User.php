<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    use HasFactory;

    protected $fillable = ['username', 'nama', 'nip', 'password', 'harus_ganti', 'aktif', 'tim_id', 'pangkat', 'golongan', 'jabatan', 'tingkat'];

    protected $hidden = ['password'];

    // Akun tidak memakai "ingat saya".
    protected $rememberTokenName = '';

    public const FUNGSI = ['pelaksana', 'koordinator', 'ketua_tim', 'keuangan', 'ppkom', 'admin'];

    private ?array $fungsiTersimpan = null;

    public function tim()
    {
        return $this->belongsTo(Tim::class);
    }

    /** Daftar fungsi akun, urut abjad. */
    public function fungsi(): array
    {
        return $this->fungsiTersimpan ??= DB::table('user_fungsi')
            ->where('user_id', $this->id)->orderBy('fungsi')->pluck('fungsi')->all();
    }

    public function punya(string ...$fungsi): bool
    {
        return (bool) array_intersect($fungsi, $this->fungsi());
    }

    public function beriFungsi(string ...$fungsi): void
    {
        DB::table('user_fungsi')->insertOrIgnore(array_map(
            fn ($f) => ['user_id' => $this->id, 'fungsi' => $f], $fungsi,
        ));
        $this->fungsiTersimpan = null;
    }

    public function aturFungsi(array $fungsi): void
    {
        DB::table('user_fungsi')->where('user_id', $this->id)->delete();
        $this->beriFungsi(...array_unique([...$fungsi, 'pelaksana']));
    }

    public function refresh()
    {
        $this->fungsiTersimpan = null;

        return parent::refresh();
    }

    /** Membuat kata sandi sementara yang wajib diganti saat masuk. */
    public function buatSandiSementara(): string
    {
        $huruf = 'abcdefghjkmnpqrstuvwxyz23456789';
        $sandi = '';
        for ($i = 0; $i < 12; $i++) {
            $sandi .= $huruf[random_int(0, strlen($huruf) - 1)];
        }
        $this->update(['password' => $sandi, 'harus_ganti' => true]);

        return $sandi;
    }

    protected function casts(): array
    {
        return ['password' => 'hashed', 'harus_ganti' => 'boolean', 'aktif' => 'boolean'];
    }
}