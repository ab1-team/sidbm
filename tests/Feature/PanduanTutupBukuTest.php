<?php

namespace Tests\Feature;

use Tests\TestCase;

class PanduanTutupBukuTest extends TestCase
{
    public function test_panduan_tutup_buku_pdf_is_a_real_public_asset(): void
    {
        $path = public_path('docs/panduan_tutup_buku_2026.pdf');

        $this->assertFileExists($path);
        $this->assertGreaterThan(10240, filesize($path));
        $this->assertStringStartsWith('%PDF-', file_get_contents($path, false, null, 0, 5));
        $this->assertStringContainsString('%%EOF', file_get_contents($path));
    }

    public function test_panduan_tutup_buku_pdf_is_served_from_public_fallback(): void
    {
        $this->get('/download/panduan_tutup_buku_2026.pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_unknown_download_returns_not_found(): void
    {
        $this->get('/download/does-not-exist.pdf')->assertNotFound();
    }
}
