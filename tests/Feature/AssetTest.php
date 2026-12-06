<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Memastikan halaman memakai aset hasil build Vite, bukan CDN.
 */
class AssetTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_login_memakai_aset_vite(): void
    {
        $response = $this->get('/login');

        $response->assertOk();

        $html = $response->getContent();

        $this->assertStringContainsString('/build/assets/', $html);
        $this->assertStringNotContainsString('cdn.jsdelivr.net/npm/bootstrap', $html);
        $this->assertStringNotContainsString('cdn.jsdelivr.net/npm/@tailwindcss', $html);
    }

    public function test_beranda_memakai_aset_vite(): void
    {
        $response = $this->get('/');

        $response->assertOk();

        $html = $response->getContent();

        $this->assertStringContainsString('/build/assets/', $html);
        $this->assertStringNotContainsString('cdn.jsdelivr.net', $html);
    }
}
