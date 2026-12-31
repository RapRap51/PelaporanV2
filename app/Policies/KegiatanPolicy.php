<?php

namespace App\Policies;

use App\Models\Kegiatan;
use App\Models\User;

class KegiatanPolicy
{
    /** Kegiatan ditutup oleh pembuatnya atau Ketua Timnya. */
    public function tutup(User $u, Kegiatan $k): bool
    {
        return $k->pembuat_id === $u->id || ($u->punya('ketua_tim') && $u->tim_id === $k->tim_id);
    }
}