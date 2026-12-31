<?php

namespace Tests\Feature;

use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class TampilanTest extends TestCase
{
    use RefreshDatabase;

    public function test_beranda_memuat_tampilan_dan_header_keamanan(): void
    {
        $this->get('/')->assertOk()->assertSee('/tampilan/app.js', false)->assertHeader(
            'Content-Security-Policy',
            "default-src 'self'; img-src 'self' blob: data:; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'",
        );
    }

    public function test_demo_seeder_menolak_database_lain(): void
    {
        $this->expectException(RuntimeException::class);

        (new DemoSeeder)->run();
    }
}
