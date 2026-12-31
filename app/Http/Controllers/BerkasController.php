<?php

namespace App\Http\Controllers;

use App\Models\Berkas;
use finfo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class BerkasController extends Controller
{
    private const EKSTENSI = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    ];

    public function store(Request $request)
    {
        $maks = config('sikeu.maks_kb');
        $file = $request->validate(['berkas' => ['required', 'file', "max:$maks"]])['berkas'];

        $mime = $this->jenisDariIsi($file->getRealPath());
        abort_unless(isset(self::EKSTENSI[$mime]), 422, 'Berkas harus PDF, JPG, PNG, WEBP, DOCX, atau XLSX.');

        $path = 'berkas/'.now()->format('Y/m').'/'.Str::uuid().'.'.self::EKSTENSI[$mime];
        abort_unless(Storage::disk('local')->put($path, file_get_contents($file->getRealPath())), 500, 'Berkas gagal disimpan.');

        $berkas = Berkas::create([
            'user_id' => $request->user()->id,
            'nama' => Str::limit(basename($file->getClientOriginalName()), 190, ''),
            'mime' => $mime,
            'ukuran' => $file->getSize(),
            'path' => $path,
        ]);

        return response()->json($berkas->only('id', 'nama'), 201);
    }

    public function show(Berkas $berkas)
    {
        abort_unless(Storage::disk('local')->exists($berkas->path), 404, 'Berkas tidak ditemukan.');
        $sebaris = str_starts_with($berkas->mime, 'image/') || $berkas->mime === 'application/pdf';

        return Storage::disk('local')->response(
            $berkas->path,
            $berkas->nama,
            ['Content-Type' => $berkas->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'],
            $sebaris ? 'inline' : 'attachment',
        );
    }

    /** Jenis berkas diperiksa dari isinya, bukan dari ekstensi nama. */
    private function jenisDariIsi(string $path): string
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);

        // DOCX dan XLSX adalah arsip ZIP; kenali dari isi arsipnya.
        if ($mime === 'application/zip' || str_starts_with($mime, 'application/vnd.openxmlformats') || $mime === 'application/octet-stream') {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::RDONLY) === true) {
                $ext = match (true) {
                    $zip->locateName('word/document.xml') !== false => 'docx',
                    $zip->locateName('xl/workbook.xml') !== false => 'xlsx',
                    default => null,
                };
                $zip->close();

                return array_search($ext, self::EKSTENSI, true) ?: 'application/zip';
            }
        }

        return $mime;
    }
}