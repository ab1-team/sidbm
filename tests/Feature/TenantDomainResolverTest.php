<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Models\User;
use App\Support\TenantResolver;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TenantDomainResolverTest extends TestCase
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
            $this->createTable($connection, 'whatsapp', ['lokasi', 'instance_name']);
            $this->createTable($connection, 'admin_invoice', ['lokasi', 'status', 'tgl_invoice']);
        }

        DB::connection('mysql')->table('kecamatan')->insert([
            $this->kecamatan(356, 'jatiyoso-dbm.sidbm.net', 'jatiyoso.sidbm.id'),
            $this->kecamatan(107, 'lendah.sidbm.net'),
        ]);
        DB::connection('mysql_b')->table('kecamatan')->insert(
            $this->kecamatan(356, 'jatiyoso-dbm.sidbm.id', 'jatiyoso-dbm.sidbm.net')
        );
        $this->createTable('mysql', 'inventaris_356', ['nama_barang']);

        foreach (['mysql' => 107, 'mysql_b' => 356] as $connection => $tenantId) {
            DB::connection($connection)->table('kabupaten')->insert([
                'id' => 1, 'kd_kab' => '33.13', 'nama_kab' => 'Kabupaten Uji',
            ]);
            $this->createTable($connection, 'users', [
                'uname', 'pass', 'namadepan', 'namabelakang', 'hp', 'lokasi',
                'level', 'jabatan', 'status', 'sejak', 'hingga',
            ]);
            $this->createTable($connection, 'level', ['nama_level']);
            $this->createTable($connection, 'jabatan', ['nama_jabatan']);
            $this->createTable($connection, 'status_pinjaman', ['kd_status', 'nama_status', 'warna_status']);
            DB::connection($connection)->table('level')->insert(['id' => 1, 'nama_level' => 'Direktur']);
            DB::connection($connection)->table('jabatan')->insert(['id' => 1, 'nama_jabatan' => 'Direktur']);
            DB::connection($connection)->table('users')->insert([
                'id' => 1, 'uname' => 'direktur', 'pass' => '', 'namadepan' => 'User',
                'namabelakang' => 'Uji', 'hp' => '', 'lokasi' => $tenantId,
                'level' => 1, 'jabatan' => 1, 'status' => '1', 'sejak' => '2020-01-01',
            ]);
            $this->createShards($connection, $tenantId);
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

    public function test_domain_variants_are_exact_first_and_bidirectional(): void
    {
        $hosts = [
            'jatiyoso.sidbm.net', 'jatiyoso.sidbm.id',
            'jatiyoso-dbm.sidbm.net', 'jatiyoso-dbm.sidbm.id',
        ];

        foreach ($hosts as $host) {
            $variants = TenantResolver::domainVariants($host);
            $this->assertSame($host, $variants[0]);
            $this->assertEqualsCanonicalizing($hosts, $variants);
            $this->assertCount(4, $variants);
        }

        $this->assertSame($hosts, TenantResolver::domainVariants(' JATIYOSO.SIDBM.NET '));
        $this->assertSame([], TenantResolver::domainVariants(null));
        $this->assertSame([], TenantResolver::domainVariants(' '));
        $this->assertSame(['example.org'], TenantResolver::domainVariants('example.org'));
        $this->assertSame(
            ['sub.jatiyoso.sidbm.net', 'sub.jatiyoso.sidbm.id'],
            TenantResolver::domainVariants('sub.jatiyoso.sidbm.net')
        );
    }

    public function test_holding_tenant_wins_over_stale_primary_alias(): void
    {
        foreach (TenantResolver::domainVariants('jatiyoso.sidbm.net') as $host) {
            $resolved = TenantResolver::resolveByDomain($host);
            $this->assertSame('mysql_b', $resolved['connection']);
            $this->assertSame('kecamatan', $resolved['type']);
            $this->assertSame(356, (int) $resolved['tenant']->id);
        }

        foreach (['lendah.sidbm.net', 'lendah.sidbm.id'] as $host) {
            $resolved = TenantResolver::resolveByDomain($host);
            $this->assertSame('mysql', $resolved['connection']);
            $this->assertSame(107, (int) $resolved['tenant']->id);
        }

        $this->assertNull(TenantResolver::resolveByDomain('unknown.example.org'));
    }

    public function test_stale_connection_reproduces_missing_dashboard_shard(): void
    {
        $this->withSession(['lokasi' => 356]);
        $legacyDomains = ['jatiyoso.sidbm.net', 'jatiyoso.sidbm.id'];
        $this->assertFalse(DB::connection('mysql_b')->table('kecamatan')
            ->whereIn('web_kec', $legacyDomains)->orWhereIn('web_alternatif', $legacyDomains)->exists());
        $this->assertSame(356, (int) DB::connection('mysql')->table('kecamatan')
            ->whereIn('web_kec', $legacyDomains)->orWhereIn('web_alternatif', $legacyDomains)->value('id'));
        $this->assertTrue(Schema::connection('mysql')->hasTable('inventaris_356'));
        $this->assertFalse(Schema::connection('mysql')->hasTable('rekening_356'));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('rekening_356');

        app(DashboardController::class)->index();
    }

    public function test_authenticated_jatiyoso_dashboard_and_related_pages_render(): void
    {
        $this->loginTenant('mysql_b', 356);

        $this->get('http://jatiyoso.sidbm.net/dashboard')
            ->assertOk()->assertViewIs('dashboard.index')
            ->assertViewHas('kec', fn ($tenant) => (int) $tenant->id === 356)
            ->assertViewHas('pinjaman_kelompok', 1);
        $this->assertSame('mysql_b', DB::getDefaultConnection());

        foreach (['/database/kelompok', '/database/penduduk', '/perguliran', '/user_lokasi'] as $path) {
            config(['database.default' => 'mysql']);
            $this->get('http://jatiyoso.sidbm.net'.$path)->assertOk();
            $this->assertSame('mysql_b', DB::getDefaultConnection());
        }

        foreach (['/database/kelompok', '/database/penduduk'] as $path) {
            $this->get('http://jatiyoso.sidbm.net'.$path, ['X-Requested-With' => 'XMLHttpRequest'])
                ->assertOk()->assertJsonPath('recordsTotal', 0);
        }
    }

    public function test_primary_tenant_dashboard_still_renders(): void
    {
        $this->loginTenant('mysql', 107);
        config(['database.default' => 'mysql_b']);

        $this->get('http://lendah.sidbm.id/dashboard')
            ->assertOk()->assertViewIs('dashboard.index')
            ->assertViewHas('kec', fn ($tenant) => (int) $tenant->id === 107)
            ->assertSee('Panduan Tutup Buku')
            ->assertSee('href="/download/panduan_tutup_buku_2026.pdf"', false)
            ->assertSee('Pahami Panduan Transaksi SI DBM');
        $this->assertSame('mysql', DB::getDefaultConnection());
    }

    public function test_dashboard_lokasi_1_menampilkan_panduan_tutup_buku_terpisah(): void
    {
        DB::connection('mysql')->table('kecamatan')->insert([
            $this->kecamatan(1, 'demo.sidbm.id'),
        ]);
        $this->createShards('mysql', 1);
        DB::connection('mysql')->table('users')->insert([
            'id' => 2, 'uname' => 'demo', 'pass' => '', 'namadepan' => 'Demo',
            'namabelakang' => 'Lokasi', 'hp' => '', 'lokasi' => 1,
            'level' => 1, 'jabatan' => 1, 'status' => '1', 'sejak' => '2020-01-01',
        ]);
        config(['database.default' => 'mysql']);
        $this->actingAs(User::on('mysql')->findOrFail(2))->withSession([
            'lokasi' => 1,
            'lokasi_user' => 1,
            'nama' => 'User Demo',
            'nama_lembaga' => 'DBM Demo',
            'menu' => [],
            'akses_menu' => [],
            'tombol' => ['tahapan_perguliran.aktif'],
            'config' => json_encode([
                'sidebarColor' => 'primary', 'sidebarType' => 'bg-white',
                'darkMode' => '', 'sidebarMini' => '', 'navbarFixed' => '',
            ]),
        ]);

        $response = $this->get('http://demo.sidbm.id/dashboard');
        $response->assertOk()->assertViewIs('dashboard.index')
            ->assertSee('Butuh Panduan Tutup Buku?')
            ->assertSee('href=\"/download/panduan_tutup_buku_2026.pdf\"', false)
            ->assertDontSee('Pahami Panduan Transaksi SI DBM')
            ->assertDontSee('/pengaturan/panduan_transaksi', false);

        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $tutupBukuAlerts = [];
        foreach ($xpath->query('//*[@role="alert"]') as $alert) {
            if (str_contains($alert->textContent, 'Butuh Panduan Tutup Buku')) {
                $tutupBukuAlerts[] = $alert;
            }
        }

        $this->assertCount(1, $tutupBukuAlerts, 'Panduan Tutup Buku untuk lokasi 1 harus tampil dalam satu container alert tersendiri.');
        $alert = $tutupBukuAlerts[0];
        $this->assertStringContainsString('Butuh Panduan Tutup Buku?', $alert->textContent);
        $this->assertStringNotContainsString('Pahami Panduan Transaksi SI DBM', $alert->textContent);

        $hrefs = [];
        foreach ($xpath->query('.//a', $alert) as $link) {
            $hrefs[] = $link->getAttribute('href');
        }
        $this->assertSame(['/download/panduan_tutup_buku_2026.pdf'], $hrefs);
        $this->get('/download/panduan_tutup_buku_2026.pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_dashboard_lokasi_lain_menampilkan_dua_alert_panduan_terpisah(): void
    {
        $this->loginTenant('mysql', 107);
        $response = $this->get('http://lendah.sidbm.id/dashboard');
        $response->assertOk();

        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        $transaksiAlerts = [];
        $tutupBukuAlerts = [];
        foreach ($xpath->query('//*[@role="alert"]') as $alert) {
            if (str_contains($alert->textContent, 'Pahami Panduan Transaksi SI DBM')) {
                $transaksiAlerts[] = $alert;
            }
            if (str_contains($alert->textContent, 'Butuh Panduan Tutup Buku')) {
                $tutupBukuAlerts[] = $alert;
            }
        }

        $this->assertCount(1, $transaksiAlerts);
        $this->assertCount(1, $tutupBukuAlerts);
        $this->assertNotSame($transaksiAlerts[0], $tutupBukuAlerts[0], 'Panduan transaksi dan tutup buku harus berada di container terpisah.');
        $this->assertStringNotContainsString('Butuh Panduan Tutup Buku', $transaksiAlerts[0]->textContent);
        $this->assertStringNotContainsString('Pahami Panduan Transaksi SI DBM', $tutupBukuAlerts[0]->textContent);
    }

    public function test_manifest_uses_alias_and_unknown_user_location_returns_404(): void
    {
        $this->get('http://jatiyoso.sidbm.net/manifest.json')
            ->assertOk()->assertJsonPath('name', 'DBM Uji 356');
        $this->get('http://unknown.example.org/user_lokasi')->assertNotFound();
    }

    private function loginTenant(string $connection, int $tenantId): void
    {
        $this->actingAs(User::on($connection)->findOrFail(1))->withSession([
            'lokasi' => $tenantId,
            'lokasi_user' => $tenantId,
            'nama' => 'User Uji',
            'nama_lembaga' => 'DBM Uji',
            'menu' => [],
            'akses_menu' => [],
            'tombol' => ['tahapan_perguliran.aktif'],
            'config' => json_encode([
                'sidebarColor' => 'primary', 'sidebarType' => 'bg-white',
                'darkMode' => '', 'sidebarMini' => '', 'navbarFixed' => '',
            ]),
        ]);
    }

    private function kecamatan(int $tenantId, string $host, ?string $alias = null): array
    {
        return [
            'id' => $tenantId, 'web_kec' => $host, 'web_alternatif' => $alias,
            'kd_kab' => '33.13', 'kd_kec' => '33.13.01', 'nama_kec' => 'Kecamatan Uji',
            'nama_lembaga_sort' => 'DBM Uji '.$tenantId, 'tgl_pakai' => '2020-01-01',
        ];
    }

    private function createTable(string $connection, string $name, array $columns): void
    {
        Schema::connection($connection)->create($name, function (Blueprint $table) use ($columns) {
            $table->increments('id');
            foreach ($columns as $column) {
                $table->string($column)->nullable();
            }
        });
    }

    private function createShards(string $connection, int $tenantId): void
    {
        $tables = [
            'rekening' => ['kode_akun', 'lev1'],
            'saldo' => ['kode_akun', 'tahun', 'bulan', 'debit', 'kredit'],
            'pinjaman_kelompok' => ['status', 'tgl_cair', 'tgl_proposal', 'id_kel'],
            'pinjaman_anggota' => ['status', 'tgl_cair', 'id_angg'],
            'transaksi' => ['rekening_debit', 'rekening_kredit', 'tgl_transaksi', 'jumlah', 'deleted_at'],
            'kelompok' => ['jenis_produk_pinjaman'],
            'anggota' => ['nama'],
        ];
        foreach ($tables as $name => $columns) {
            $this->createTable($connection, $name.'_'.$tenantId, $columns);
        }

        DB::connection($connection)->table('rekening_'.$tenantId)->insert([
            'id' => 1, 'kode_akun' => '1.1.01.01', 'lev1' => '1',
        ]);
        DB::connection($connection)->table('pinjaman_kelompok_'.$tenantId)->insert([
            'id' => 1, 'status' => 'A', 'tgl_cair' => '2020-01-01',
        ]);
    }
}
