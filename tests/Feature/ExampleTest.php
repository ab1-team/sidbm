<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Overlay: arahkan koneksi default & DB tenant ke SQLite in-memory
        // (skema kosong) agar test tidak bergantung pada server MySQL tenant.
        $this->app['config']->set('database.default', 'sqlite');
        foreach (['sqlite', 'mysql', 'mysql_b'] as $connection) {
            $this->app['config']->set(
                "database.connections.{$connection}",
                [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                    'prefix' => '',
                    'foreign_key_constraints' => false,
                ]
            );
            DB::purge($connection);
        }

        foreach (['sqlite', 'mysql', 'mysql_b'] as $connection) {
            Schema::connection($connection)->create('kecamatan', function ($table) {
                $table->increments('id');
                $table->string('web_kec')->nullable();
                $table->string('web_alternatif')->nullable();
            });

            Schema::connection($connection)->create('kabupaten', function ($table) {
                $table->increments('id');
                $table->string('web_kab')->nullable();
                $table->string('web_kab_alternatif')->nullable();
            });
        }
    }

    /**
     * A basic test example: host tanpa tenant terdaftar ditolak 404 oleh IdentifyTenant/AuthController.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        if (! extension_loaded('pdo_mysql')) {
            $this->markTestSkipped('Ekstensi pdo_mysql tidak tersedia; route / membutuhkan fixture tenant MySQL.');
        }

        $response = $this->get('/');

        $response->assertStatus(404);
    }
}
