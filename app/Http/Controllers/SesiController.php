<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class SesiController extends Controller
{
    private const PERCOBAAN = 8;

    private const JEDA_DETIK = 15 * 60;

    public function masuk(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:60'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $username = Str::lower(trim($data['username']));
        $kunci = 'masuk:'.$username.'|'.$request->ip();

        abort_if(RateLimiter::tooManyAttempts($kunci, self::PERCOBAAN), 429, 'Terlalu banyak percobaan. Coba lagi 15 menit lagi.');

        if (! Auth::attempt(['username' => $username, 'password' => $data['password'], 'aktif' => true])) {
            RateLimiter::hit($kunci, self::JEDA_DETIK);
            abort(401, 'Nama pengguna atau kata sandi salah.');
        }

        RateLimiter::clear($kunci);
        $request->session()->regenerate();

        return $this->saya($request);
    }

    public function saya(Request $request)
    {
        $u = $request->user();

        return response()->json($u->only('id', 'username', 'nama', 'harus_ganti', 'tim_id') + ['fungsi' => $u->fungsi()]);
    }

    public function keluar(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }

    public function sandi(Request $request)
    {
        $data = $request->validate([
            'lama' => ['required', 'string', 'current_password'],
            'baru' => ['required', 'string', 'min:10', 'max:200', 'different:lama'],
        ]);

        $request->user()->update(['password' => $data['baru'], 'harus_ganti' => false]);
        $request->session()->regenerate();

        return response()->json(['ok' => true]);
    }
}