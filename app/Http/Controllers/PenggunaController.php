<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PenggunaController extends Controller
{
    public function index()
    {
        return User::orderBy('nama')->get()->map(fn (User $u) => $this->tampil($u));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->aturan() + [
            'username' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9._]+$/', 'unique:users,username'],
            'nama' => ['required', 'string', 'max:160'],
            'nip' => ['nullable', 'string', 'max:30'],
        ]);

        $u = DB::transaction(function () use ($data) {
            $u = User::create(collect($data)->except('fungsi')->all());
            $u->aturFungsi($data['fungsi']);

            return $u;
        });

        return response()->json($this->tampil($u->refresh()), 201);
    }

    public function update(Request $request, User $pengguna)
    {
        $data = $request->validate($this->aturan() + ['aktif' => ['required', 'boolean']]);

        abort_if(
            $pengguna->is($request->user()) && (! $data['aktif'] || ! in_array('admin', $data['fungsi'], true)),
            422,
            'Anda tidak bisa menonaktifkan atau mencabut fungsi admin dari akun sendiri.',
        );

        DB::transaction(function () use ($pengguna, $data) {
            $pengguna->update(['tim_id' => $data['tim_id'] ?? null, 'aktif' => $data['aktif']] + collect($data)->only('pangkat', 'golongan', 'jabatan', 'tingkat')->all());
            $pengguna->aturFungsi($data['fungsi']);
        });

        return response()->json($this->tampil($pengguna->refresh()));
    }

    public function sandiSementara(User $pengguna)
    {
        return response()->json(['sandi' => $pengguna->buatSandiSementara()]);
    }

    private function aturan(): array
    {
        return [
            'fungsi' => ['present', 'array'],
            'fungsi.*' => ['string', Rule::in(User::FUNGSI)],
            'tim_id' => ['nullable', 'integer', 'exists:tim,id'],
            'pangkat' => ['sometimes', 'nullable', 'string', 'max:60'],
            'golongan' => ['sometimes', 'nullable', 'string', 'max:10'],
            'jabatan' => ['sometimes', 'nullable', 'string', 'max:160'],
            'tingkat' => ['sometimes', 'nullable', 'in:A,B,C,D'],
        ];
    }

    private function tampil(User $u): array
    {
        return $u->only('id', 'username', 'nama', 'nip', 'tim_id', 'aktif', 'harus_ganti', 'pangkat', 'golongan', 'jabatan', 'tingkat') + ['fungsi' => $u->fungsi()];
    }
}