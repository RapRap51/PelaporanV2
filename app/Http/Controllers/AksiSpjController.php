<?php

namespace App\Http\Controllers;

use App\Layanan\AlurSpj;
use App\Models\Spj;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AksiSpjController extends Controller
{
    public function __invoke(Request $request, Spj $spj, AlurSpj $alur)
    {
        $data = $request->validate([
            'aksi' => ['required', Rule::in(AlurSpj::AKSI)],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'fisik' => ['sometimes', 'array', 'max:200'],
            'fisik.*' => ['integer'],
        ]);

        return response()->json($alur->jalankan($spj, $data['aksi'], $request->user(), $data));
    }
}