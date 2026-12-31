<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AkunAktif
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user()->aktif) {
            Auth::logout();
            $request->session()->invalidate();
            abort(401, 'Akun ini sudah dinonaktifkan.');
        }

        return $next($request);
    }
}