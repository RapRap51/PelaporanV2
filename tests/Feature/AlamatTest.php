<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Skenario;
use Tests\TestCase;

class AlamatTest extends TestCase
{
    use RefreshDatabase;

    public function test_id_tidak_sah_404(): void
    {
        $s = new Skenario;
        $this->actingAs($s->user('admin'));

        foreach (['spj/abc', 'spj/99999999999999999999', 'kegiatan/abc', 'berkas/abc', 'rekening/abc/riwayat'] as $alamat) {
            $this->getJson("/api/$alamat")->assertStatus(404);
        }
    }
}