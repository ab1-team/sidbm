<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PanduanTutupBukuTest extends TestCase
{
    protected function setUp(): void
    {
        set_error_handler(function ($severity) {
            return $severity === E_DEPRECATED || $severity === E_USER_DEPRECATED;
        });

        parent::setUp();

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'database.default' => 'mysql',
            'tenant.suffix' => '_356',
        ]);

        foreach (['mysql', 'mysql_b'] as $connection) {
            config(["database.connections.{$connection}" => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ]]);
            DB::purge($connection);

            $this->createTable($connection, 'kecamatan', [
                'web_kec', 'web_alternatif', 'kd_kab', 'kd_kec', 'nama_kec',
                'nama_lembaga_sort', 'tgl_pakai', 'logo',
            ]);
            $this->createTable($connection, 'kabupaten', [
                'web_kab', 'web_kab_alternatif', 'kd_kab', 'nama_kab',
            ]);
        }
    }

    protected function tearDown(): void
    {
        try {
            DB::purge('mysql');
            DB::purge('mysql_b');
            parent::tearDown();
        } finally {
            restore_error_handler();
        }
    }

    private function createTable(string $connection, string $table, array $columns): void
    {
        Schema::connection($connection)->create($table, function (Blueprint $blueprint) use ($columns): void {
            $blueprint->increments('id');

            foreach ($columns as $column) {
                $blueprint->string($column)->nullable();
            }
        });
    }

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

    public function test_dashboard_panduan_tutup_buku_memiliki_container_sendiri_dan_tampil_semua_lokasi(): void
    {
        $blade = file_get_contents(resource_path('views/dashboard/index.blade.php'));

        $this->assertSame(1, substr_count($blade, "@if (Session::get('lokasi') != '1')"));
        $this->assertSame(1, substr_count($blade, 'Pahami Panduan Transaksi SI DBM'));
        $this->assertSame(1, substr_count($blade, 'Butuh Panduan Tutup Buku?'));
        $this->assertSame(1, substr_count($blade, 'href="/download/panduan_tutup_buku_2026.pdf"'));

        $conditionalStart = strpos($blade, "@if (Session::get('lokasi') != '1')");
        $conditionalEnd = strpos($blade, '@endif', $conditionalStart);
        $conditionalBlock = substr($blade, $conditionalStart, $conditionalEnd - $conditionalStart);
        $tutupBukuStart = strpos($blade, 'Butuh Panduan Tutup Buku?');

        $this->assertStringContainsString('Pahami Panduan Transaksi SI DBM', $conditionalBlock);
        $this->assertStringNotContainsString('Butuh Panduan Tutup Buku?', $conditionalBlock);
        $this->assertGreaterThan($conditionalEnd, $tutupBukuStart, 'Blok Panduan Tutup Buku harus di luar kondisi lokasi != 1.');
    }
}
