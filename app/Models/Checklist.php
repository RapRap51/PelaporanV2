<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Checklist extends Model
{
    protected $table = 'checklist';

    public $timestamps = false;

    protected $fillable = ['grup', 'kode', 'nama', 'syarat'];

    public static function untuk(Spj $spj): Collection
    {
        return self::berlaku($spj->jenisBelanja, $spj->epurch, $spj->metode);
    }

    /** Syarat: '' selalu, 'ep' e-purchasing, 'ls' metode LS, 'j:<kode>' jenis tertentu. */
    public static function berlaku(JenisBelanja $jenis, bool $epurch, ?string $metode): Collection
    {
        return self::where('grup', $jenis->grup)->orderBy('id')->get()->filter(fn (self $c) => match (true) {
            $c->syarat === '' => true,
            $c->syarat === 'ep' => $epurch,
            $c->syarat === 'ls' => $metode === 'LS',
            default => $c->syarat === "j:{$jenis->kode}",
        })->values();
    }
}