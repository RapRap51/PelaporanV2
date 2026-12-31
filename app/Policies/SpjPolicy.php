<?php

namespace App\Policies;

use App\Models\Spj;
use App\Models\User;

class SpjPolicy
{
    public const BISA_DIUBAH = ['draf', 'dikembalikan'];

    /** Hanya pemilik, hanya saat draf atau dikembalikan. Tanpa pengecualian admin atau keuangan. */
    public function update(User $u, Spj $spj): bool
    {
        return $spj->pemilik_id === $u->id && in_array($spj->status, self::BISA_DIUBAH, true);
    }
}