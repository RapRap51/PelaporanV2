<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class Fungsi
{
    public function handle(Request $request, Closure $next, string ...$fungsi)
    {
        abort_unless($request->user()->punya(...$fungsi), 403, 'Akun Anda tidak berwenang untuk tindakan ini.');

        return $next($request);
    }
}