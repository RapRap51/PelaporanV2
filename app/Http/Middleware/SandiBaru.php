<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SandiBaru
{
    public function handle(Request $request, Closure $next)
    {
        abort_if($request->user()->harus_ganti, 423, 'Ganti kata sandi sementara Anda lebih dulu.');

        return $next($request);
    }
}