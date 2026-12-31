<?php

namespace App\Http\Controllers;

use App\Models\JenisBelanja;
use App\Models\User;
use Illuminate\Http\Request;

class JenisBelanjaController extends Controller
{
    public function index()
    {
        return JenisBelanja::orderBy('id')->get();
    }

    public function update(Request $request, JenisBelanja $jenis)
    {
        $data = $request->validate([
            'verifikator_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'templat_uraian' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]);

        if (($data['verifikator_id'] ?? null) !== null) {
            $u = User::find($data['verifikator_id']);
            abort_unless($u->aktif && $u->punya('keuangan'), 422, 'Verifikator harus pengelola keuangan yang aktif.');
        }
        $jenis->update($data);

        return response()->json($jenis);
    }
}