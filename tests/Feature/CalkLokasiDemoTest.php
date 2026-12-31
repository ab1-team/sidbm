<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Regresi CALK + laporan Alokasi Laba untuk lokasi demo (kecamatan id 1).
 *
 * Root cause production 500: query breakdown per-desa melakukan JOIN antara
 * tabel `alokasi_laba_desa` (collation utf8mb4_unicode_ci dari migration) dan
 * `desa` (utf8mb4_general_ci di server sidbm) sehingga MySQL gagal 1267
 * "Illegal mix of collations". Perbaikan memetakan nama desa di PHP tanpa JOIN.
 *
 * Fixture memakai bentuk data lokasi demo production: 4 desa dengan kd_desa
 * 3308192001..2004 / kode_desa 33.08.19.2001..2004 dan nama akun 2.1.04.*
 * sesuai COA demo.
 */
class CalkLokasiDemoTest extends TestCase
{
    private const LOKASI = 1;

    private const KEC = '33.08.19';

    private const KAB = '33.08';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'tenant.suffix' => '_'.self::LOKASI,
            'tenant.is_kab' => false,
            'database.default' => 'calk_demo_test',
            'database.connections.calk_demo_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
        ]);
        DB::purge('calk_demo_test');

        $schema = Schema::connection('calk_demo_test');

        $schema->create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->string('uname')->nullable();
            $table->string('pass')->nullable();
            $table->integer('lokasi')->nullable();
            $table->string('level')->nullable();
            $table->string('jabatan')->nullable();
            $table->string('status')->nullable();
            $table->string('sejak')->nullable();
            $table->string('hingga')->nullable();
            $table->string('remember_token')->nullable();
        });
        $schema->create('kabupaten', function (Blueprint $table) {
            $table->increments('id');
            $table->string('kd_kab');
            $table->string('nama_kab');
        });
        $schema->create('kecamatan', function (Blueprint $table) {
            $table->increments('id');
            $table->string('kd_kec');
            $table->string('kd_kab')->nullable();
            $table->string('nama_lembaga_sort')->nullable();
            $table->string('sebutan_kec')->nullable();
            $table->string('nama_kec')->nullable();
            $table->string('nomor_bh')->nullable();
            $table->string('alamat_kec')->nullable();
            $table->string('telpon_kec')->nullable();
            $table->string('email_kec')->nullable();
            $table->string('logo')->nullable();
            $table->text('calk')->nullable();
            $table->string('sebutan_level_1')->nullable();
            $table->string('sebutan_level_2')->nullable();
            $table->string('sebutan_level_3')->nullable();
            $table->string('nama_tv_long')->nullable();
            $table->string('nama_bp_long')->nullable();
            $table->date('tgl_pakai')->nullable();
        });
        $schema->create('tanda_tangan_dokumen', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('lokasi')->nullable();
            $table->integer('dokumen_pinjaman_id')->nullable();
            $table->text('tanda_tangan')->nullable();
            $table->string('jenis_laporan')->nullable();
        });
        $schema->create('personalia', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('lokasi')->nullable();
            $table->string('sebutan')->nullable();
            $table->string('nama')->nullable();
        });
        $schema->create('sebutan_desa', function (Blueprint $table) {
            $table->integer('id');
            $table->string('sebutan_desa');
        });
        $schema->create('desa', function (Blueprint $table) {
            $table->string('kd_desa');
            $table->string('kode_desa');
            $table->string('kd_kec');
            $table->string('nama_desa');
            $table->integer('sebutan')->nullable();
        });
        $schema->create('calk', function (Blueprint $table) {
            $table->increments('id');
            $table->string('lokasi')->nullable();
            $table->string('tanggal')->nullable();
            $table->text('catatan')->nullable();
        });
        $schema->create('akun_level_1', function (Blueprint $table) {
            $table->increments('id');
            $table->string('kode_akun');
            $table->string('nama_akun');
            $table->string('lev1');
        });
        $schema->create('akun_level_2', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('parent_id');
            $table->string('kode_akun');
            $table->string('nama_akun');
        });
        $schema->create('akun_level_3', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('parent_id');
            $table->string('kode_akun');
            $table->string('nama_akun');
        });
        $schema->create('rekening_'.self::LOKASI, function (Blueprint $table) {
            $table->increments('id');
            $table->string('parent_id')->nullable();
            $table->string('lev1');
            $table->string('lev2')->nullable();
            $table->string('lev3')->nullable();
            $table->string('lev4')->nullable();
            $table->string('kode_akun');
            $table->string('nama_akun');
            $table->string('jenis_mutasi')->nullable();
            $table->string('tgl_nonaktif')->nullable();
        });
        $schema->create('saldo_'.self::LOKASI, function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('kode_akun');
            $table->integer('tahun');
            $table->integer('bulan');
            $table->double('debit')->default(0);
            $table->double('kredit')->default(0);
        });
        $schema->create('transaksi_'.self::LOKASI, function (Blueprint $table) {
            $table->increments('idt');
            $table->string('kode')->nullable();
            $table->string('tgl_transaksi')->nullable();
            $table->string('rekening_debit');
            $table->string('rekening_kredit');
            $table->string('idtp')->default('0');
            $table->string('id_pinj')->default('0');
            $table->string('id_pinj_i')->default('0');
            $table->string('keterangan_transaksi')->nullable();
            $table->string('relasi')->nullable();
            $table->double('jumlah')->default(0);
            $table->string('urutan')->default('0');
            $table->integer('id_user')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $migration = require database_path('migrations/2026_12_30_000000_create_alokasi_laba_desa_table.php');
        $migration->up();

        $this->withoutMiddleware();
        $this->seedDemo();
        $this->actingAs(User::on('calk_demo_test')->findOrFail(1));
        $this->withSession([
            'lokasi' => self::LOKASI,
            'lokasi_user' => self::LOKASI,
            'nama' => 'Operator Demo',
            'nama_lembaga' => 'BUMDesma Demo',
            'menu' => [],
            'akses_menu' => [],
            'tombol' => [],
            'config' => json_encode([
                'sidebarColor' => 'primary',
                'sidebarType' => 'bg-white',
                'darkMode' => '',
                'sidebarMini' => '',
                'navbarFixed' => '',
            ]),
        ]);
    }

    private function rekening(string $kode, string $nama, string $lev1, string $lev2, string $lev3, string $lev4, string $parentId): void
    {
        DB::table('rekening_'.self::LOKASI)->insert([
            'parent_id' => $parentId,
            'lev1' => $lev1,
            'lev2' => $lev2,
            'lev3' => $lev3,
            'lev4' => $lev4,
            'kode_akun' => $kode,
            'nama_akun' => $nama,
            'jenis_mutasi' => in_array($lev1, ['2', '3', '4']) ? 'kredit' : 'debit',
            'tgl_nonaktif' => null,
        ]);
    }

    private function saldo(string $id, string $kode, int $tahun, int $bulan, float $debit, float $kredit): void
    {
        DB::table('saldo_'.self::LOKASI)->insert([
            'id' => $id,
            'kode_akun' => $kode,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'debit' => $debit,
            'kredit' => $kredit,
        ]);
    }

    private function alokasiDesa(string $kdDesa, string $kodeAkun, int $tahun, float $nominal): void
    {
        $now = date('Y-m-d H:i:s');
        DB::table('alokasi_laba_desa')->insert([
            'kd_kec' => self::KEC,
            'kd_desa' => $kdDesa,
            'kode_akun' => $kodeAkun,
            'tahun' => $tahun,
            'nominal' => $nominal,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function seedDemo(): void
    {
        DB::table('users')->insert([
            'id' => 1,
            'name' => 'Operator Demo',
            'lokasi' => self::LOKASI,
            'level' => '1',
            'jabatan' => '1',
            'status' => '1',
            'sejak' => '2018-01-01',
            'hingga' => null,
        ]);

        DB::table('kabupaten')->insert([
            'kd_kab' => self::KAB,
            'nama_kab' => 'Kabupaten Demo',
        ]);
        DB::table('kecamatan')->insert([
            'id' => self::LOKASI,
            'kd_kec' => self::KEC,
            'kd_kab' => self::KAB,
            'nama_lembaga_sort' => 'BUMDesma Demo Lkd',
            'sebutan_kec' => 'Kecamatan',
            'nama_kec' => 'Demo',
            'nomor_bh' => 'SK Demo',
            'alamat_kec' => 'Alamat Demo',
            'telpon_kec' => '000',
            'email_kec' => 'demo@example.test',
            'logo' => null,
            'calk' => json_encode(['peraturan_desa' => 'Perdes Demo 1', 'calk' => ['A' => '']]),
            'sebutan_level_1' => 'Ketua',
            'sebutan_level_2' => 'Kabag Adm',
            'sebutan_level_3' => 'Kabag Keu',
            'nama_tv_long' => 'Verifikator Demo',
            'nama_bp_long' => 'Pengawas Demo',
            'tgl_pakai' => '2018-01-01',
        ]);
        DB::table('tanda_tangan_dokumen')->insert([
            'lokasi' => self::LOKASI,
            'dokumen_pinjaman_id' => 0,
            'tanda_tangan' => json_encode('TTD Demo'),
            'jenis_laporan' => 'pelaporan',
        ]);

        DB::table('sebutan_desa')->insert(['id' => 1, 'sebutan_desa' => 'Desa']);
        // Bentuk data lokasi demo production (kecamatan id 1): 4 desa.
        DB::table('desa')->insert([
            ['kd_desa' => '3308192001', 'kode_desa' => '33.08.19.2001', 'kd_kec' => self::KEC, 'nama_desa' => 'Tembelanggunung', 'sebutan' => 1],
            ['kd_desa' => '3308192002', 'kode_desa' => '33.08.19.2002', 'kd_kec' => self::KEC, 'nama_desa' => 'Pamutuh', 'sebutan' => 1],
            ['kd_desa' => '3308192003', 'kode_desa' => '33.08.19.2003', 'kd_kec' => self::KEC, 'nama_desa' => 'Wonosido', 'sebutan' => 1],
            ['kd_desa' => '3308192004', 'kode_desa' => '33.08.19.2004', 'kd_kec' => self::KEC, 'nama_desa' => 'Timbangsari', 'sebutan' => 1],
        ]);

        DB::table('akun_level_1')->insert([
            ['id' => 1, 'kode_akun' => '1', 'nama_akun' => 'Aset', 'lev1' => '1'],
            ['id' => 2, 'kode_akun' => '2', 'nama_akun' => 'Kewajiban', 'lev1' => '2'],
            ['id' => 3, 'kode_akun' => '3', 'nama_akun' => 'Ekuitas', 'lev1' => '3'],
        ]);
        DB::table('akun_level_2')->insert([
            ['id' => 11, 'parent_id' => 1, 'kode_akun' => '1.1', 'nama_akun' => 'Aset Lancar'],
            ['id' => 21, 'parent_id' => 2, 'kode_akun' => '2.1', 'nama_akun' => 'Kewajiban Jangka Pendek'],
            ['id' => 31, 'parent_id' => 3, 'kode_akun' => '3.2', 'nama_akun' => 'Ekuitas Lainnya'],
        ]);
        DB::table('akun_level_3')->insert([
            ['id' => 111, 'parent_id' => 11, 'kode_akun' => '1.1.01', 'nama_akun' => 'Kas'],
            ['id' => 211, 'parent_id' => 21, 'kode_akun' => '2.1.04', 'nama_akun' => 'Utang Laba'],
            ['id' => 311, 'parent_id' => 31, 'kode_akun' => '3.2.01', 'nama_akun' => 'Laba Ditahan'],
            ['id' => 312, 'parent_id' => 31, 'kode_akun' => '3.2.02', 'nama_akun' => 'Laba Rugi Tahun Berjalan'],
        ]);

        $this->rekening('1.1.01.01', 'Kas Tunai', '1', '1', '1', '1', '111');
        // Nama akun 2.1.04.* sesuai COA lokasi demo production.
        $this->rekening('2.1.04.01', 'Utang Laba Bagian Masyarakat', '2', '1', '4', '1', '211');
        $this->rekening('2.1.04.02', 'Utang Laba Bagian Desa', '2', '1', '4', '2', '211');
        $this->rekening('2.1.04.03', 'Utang Laba Bagian Penyerta Modal', '2', '1', '4', '3', '211');
        $this->rekening('2.1.04.05', 'Utang Laba untuk Peningkatan Kapasitas', '2', '1', '4', '5', '211');
        $this->rekening('2.1.04.06', 'Utang Laba untuk Dana Sosial', '2', '1', '4', '6', '211');
        $this->rekening('3.2.01.01', 'Laba Ditahan', '3', '2', '1', '1', '311');
        $this->rekening('3.2.02.01', 'Laba/Rugi Tahun Berjalan', '3', '2', '2', '1', '312');
        $this->rekening('4.1.01.01', 'Pendapatan Jasa', '4', '1', '1', '1', '0');
        $this->rekening('5.1.01.01', 'Biaya Operasional', '5', '1', '1', '1', '0');

        // Saldo 2026 setelah alokasi laba 2025: Aset 5.000 = Kewajiban 1.000 + Ekuitas 4.000.
        $this->saldo('110101202600', '1.1.01.01', 2026, 0, 5000, 0);
        $this->saldo('210401202600', '2.1.04.01', 2026, 0, 0, 150);
        $this->saldo('210402202600', '2.1.04.02', 2026, 0, 0, 500);
        $this->saldo('210403202600', '2.1.04.03', 2026, 0, 0, 100);
        $this->saldo('210405202600', '2.1.04.05', 2026, 0, 0, 50);
        $this->saldo('210406202600', '2.1.04.06', 2026, 0, 0, 200);
        $this->saldo('320101202600', '3.2.01.01', 2026, 0, 0, 4000);
        $this->saldo('320201202600', '3.2.02.01', 2026, 0, 0, 0);
        $this->saldo('410101202600', '4.1.01.01', 2026, 0, 0, 0);
        $this->saldo('510101202600', '5.1.01.01', 2026, 0, 0, 0);

        // Saldo kecamatan lama posisi 4-6 (LABA DITAHAN).
        foreach ([4 => 800, 5 => 100, 6 => 50] as $urut => $nilai) {
            $this->saldo('3308192026'.str_pad((string) $urut, 3, '0', STR_PAD_LEFT), self::KEC, 2026, 0, 0, $nilai);
        }

        // Breakdown desa Utang Laba Bagian Desa 2026 (total 500 = saldo 2.1.04.02).
        $this->alokasiDesa('3308192001', '2.1.04.02', 2026, 100);
        $this->alokasiDesa('3308192002', '2.1.04.02', 2026, 150);
        $this->alokasiDesa('3308192003', '2.1.04.02', 2026, 200);
        $this->alokasiDesa('3308192004', '2.1.04.02', 2026, 50);

        DB::table('transaksi_'.self::LOKASI)->insert([
            'tgl_transaksi' => '2026-01-02',
            'rekening_debit' => '3.2.01.01',
            'rekening_kredit' => '2.1.04.01',
            'keterangan_transaksi' => 'Alokasi laba tahun 2025',
            'relasi' => '-',
            'jumlah' => 1000,
            'id_user' => 1,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function teks(string $html): string
    {
        return preg_replace('/\s+/', ' ', strip_tags($html));
    }

    private function nominalPolos(string $teks, string $label): float
    {
        $this->assertSame(
            1,
            preg_match('/'.preg_quote($label, '/').'\s+([\d,]+\.\d{2})/', $teks, $m),
            'Label "'.$label.'" dengan nominal harus tampil pada laporan.'
        );

        return (float) str_replace(',', '', $m[1]);
    }

    public function test_calk_lokasi_demo_http_200_tanpa_join_collation_dan_angka_sesuai_data(): void
    {
        $conn = DB::connection('calk_demo_test');
        $conn->enableQueryLog();

        $response = $this->post('/pelaporan/preview', [
            'tahun' => 2026,
            'bulan' => '12',
            'hari' => '31',
            'laporan' => 'calk',
            'type' => 'html',
        ]);

        $response->assertOk();
        $html = $response->getContent();
        $teks = $this->teks($html);

        // Bukan halaman error: CALK lokasi demo tampil.
        $this->assertStringContainsString('CATATAN ATAS LAPORAN KEUANGAN', $teks);
        $this->assertStringContainsString('BUMDesma Demo Lkd', $teks);
        $this->assertStringNotContainsString('Ada selisih antara Jumlah Aset dan Jumlah Liabilitas + Ekuitas', $teks);

        // Akun 2.1.04.* + saldo sesuai data lokasi demo.
        $this->assertEqualsWithDelta(150.0, $this->nominalPolos($teks, 'Utang Laba Bagian Masyarakat'), 0.001);
        $this->assertEqualsWithDelta(500.0, $this->nominalPolos($teks, 'Utang Laba Bagian Desa'), 0.001);
        $this->assertEqualsWithDelta(100.0, $this->nominalPolos($teks, 'Utang Laba Bagian Penyerta Modal'), 0.001);
        $this->assertEqualsWithDelta(50.0, $this->nominalPolos($teks, 'Utang Laba untuk Peningkatan Kapasitas'), 0.001);
        $this->assertEqualsWithDelta(200.0, $this->nominalPolos($teks, 'Utang Laba untuk Dana Sosial'), 0.001);
        $this->assertEqualsWithDelta(1000.0, $this->nominalPolos($teks, 'Jumlah Alokasi Laba'), 0.001);

        // Breakdown per-desa untuk Utang Laba Bagian Desa (dari alokasi_laba_desa).
        $this->assertMatchesRegularExpression('/Utang Laba Bagian Desa\s+500\.00\s+Tembelanggunung\s+100\.00\s+Pamutuh\s+150\.00\s+Wonosido\s+200\.00\s+Timbangsari\s+50\.00/', $teks);
        $this->assertMatchesRegularExpression('/Desa Tembelanggunung\s*:\s*0\.00\s+100\.00\s+100\.00/', $teks);
        $this->assertMatchesRegularExpression('/Desa Pamutuh\s*:\s*0\.00\s+150\.00\s+150\.00/', $teks);
        $this->assertMatchesRegularExpression('/Desa Wonosido\s*:\s*0\.00\s+200\.00\s+200\.00/', $teks);
        $this->assertMatchesRegularExpression('/Desa Timbangsari\s*:\s*0\.00\s+50\.00\s+50\.00/', $teks);

        // LABA DITAHAN + total alokasi konsisten.
        $this->assertEqualsWithDelta(950.0, $this->nominalPolos($teks, 'Jumlah LABA DITAHAN'), 0.001);
        $this->assertEqualsWithDelta(800.0, $this->nominalPolos($teks, 'Penambahan Modal DBM'), 0.001);
        $this->assertEqualsWithDelta(1950.0, $this->nominalPolos($teks, 'Total Alokasi Laba Usaha'), 0.001);

        // Regresi collation: tidak boleh ada JOIN antara alokasi_laba_desa dan desa.
        $queries = array_column($conn->getQueryLog(), 'query');
        $alokasiQueries = array_values(array_filter($queries, fn ($q) => stripos($q, 'alokasi_laba_desa') !== false));
        $this->assertNotEmpty($alokasiQueries, 'Query alokasi_laba_desa harus dijalankan untuk breakdown desa.');
        foreach ($alokasiQueries as $q) {
            $this->assertDoesNotMatchRegularExpression(
                '/\bjoin\b/i',
                $q,
                'Query alokasi_laba_desa tidak boleh JOIN tabel desa (rawan MySQL 1267 collation): '.$q
            );
        }

        $conn->disableQueryLog();
    }

    public function test_calk_awal_tahun_lokasi_demo_http_200(): void
    {
        $response = $this->post('/pelaporan/preview', [
            'tahun' => 2026,
            'bulan' => '1',
            'hari' => '1',
            'laporan' => 'calk',
            'type' => 'html',
        ]);

        $response->assertOk();
        $teks = $this->teks($response->getContent());
        $this->assertStringContainsString('CATATAN ATAS LAPORAN KEUANGAN', $teks);
        $this->assertStringContainsString('BUMDesma Demo Lkd', $teks);
        $this->assertMatchesRegularExpression('/Utang Laba Bagian Desa\s+500\.00\s+Tembelanggunung\s+100\.00\s+Pamutuh\s+150\.00\s+Wonosido\s+200\.00\s+Timbangsari\s+50\.00/', $teks);
    }

    public function test_laporan_alokasi_laba_lokasi_demo_http_200_dan_breakdown_desa_tanpa_join(): void
    {
        $conn = DB::connection('calk_demo_test');
        $conn->enableQueryLog();

        $response = $this->post('/pelaporan/preview', [
            'tahun' => 2026,
            'bulan' => '12',
            'hari' => '31',
            'laporan' => 'alokasi_laba',
            'type' => 'html',
        ]);

        $response->assertOk();
        $teks = $this->teks($response->getContent());
        $this->assertStringContainsString('ALOKASI PEMBAGIAN LABA USAHA', $teks);
        $this->assertMatchesRegularExpression('/Utang Laba Bagian Desa Rp\. 500\.00\s+Tembelanggunung Rp\. 100\.00\s+Pamutuh Rp\. 150\.00\s+Wonosido Rp\. 200\.00\s+Timbangsari Rp\. 50\.00/', $teks);

        $queries = array_column($conn->getQueryLog(), 'query');
        $alokasiQueries = array_values(array_filter($queries, fn ($q) => stripos($q, 'alokasi_laba_desa') !== false));
        $this->assertNotEmpty($alokasiQueries, 'Query alokasi_laba_desa harus dijalankan untuk breakdown desa.');
        foreach ($alokasiQueries as $q) {
            $this->assertDoesNotMatchRegularExpression(
                '/\bjoin\b/i',
                $q,
                'Query alokasi_laba_desa tidak boleh JOIN tabel desa (rawan MySQL 1267 collation): '.$q
            );
        }

        $conn->disableQueryLog();
    }
}
