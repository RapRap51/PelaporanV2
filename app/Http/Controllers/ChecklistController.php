<?php

namespace App\Http\Controllers;

use App\Models\Checklist;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ChecklistController extends Controller
{
    public function index()
    {
        return Checklist::orderBy('grup')->orderBy('id')->get();
    }

    public function store(Request $request)
    {
        return response()->json(Checklist::create($this->data($request)), 201);
    }

    public function update(Request $request, Checklist $checklist)
    {
        $checklist->update($this->data($request, $checklist));

        return response()->json($checklist);
    }

    public function destroy(Checklist $checklist)
    {
        try {
            DB::transaction(fn () => $checklist->delete());
        } catch (QueryException $e) {
            abort_if($e->getCode() === '23503', 422, 'Dokumen ini sudah dipakai pada SPJ.');
            throw $e;
        }

        return response()->json(['ok' => true]);
    }

    private function data(Request $request, ?Checklist $lama = null): array
    {
        $data = $request->validate([
            'grup' => ['required', 'in:mamin,perjadin,honor,rutin,jasa,lain'],
            'kode' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/',
                Rule::unique('checklist', 'kode')->where('grup', $request->input('grup'))->ignore($lama)],
            'nama' => ['required', 'string', 'max:160'],
            'syarat' => ['present', 'nullable', 'string', 'max:40', 'regex:/^(ep|ls|j:[a-z_]+)$/'],
        ]);
        $data['syarat'] ??= '';

        return $data;
    }
}