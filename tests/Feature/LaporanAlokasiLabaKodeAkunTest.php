<?php

namespace Tests\Feature;

use App\Http\Controllers\PelaporanController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\TestCase;

class LaporanAlokasiLabaKodeAkunTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'tenant.suffix' => '_1',
            'database.default' => 'alokasi_test',
            'database.connections.alokasi_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
        ]);
        DB::purge('alokasi_test');

        $schema = Schema::connection('alokasi_test');
        $schema->create('rekening_1', function (Blueprint $table) {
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

        $schema->create('saldo_1', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('kode_akun');
            $table->integer('tahun');
            $table->integer('bulan');
            $table->double('debit')->default(0);
            $table->double('kredit')->default(0);
        });
        $schema->create('transaksi_1', function (Blueprint $table) {
            $table->string('idt')->primary();
            $table->string('rekening_debit');
            $table->string('rekening_kredit');
            $table->string('tgl_transaksi')->nullable();
            $table->string('keterangan_transaksi')->nullable();
            $table->double('jumlah')->default(0);
            $table->string('deleted_at')->nullable();
        });
        $schema->create('desa', function (Blueprint $table) {
            $table->string('kd_desa');
            $table->string('kode_desa');
            $table->string('kd_kec');
            $table->string('nama_desa');
            $table->integer('sebutan')->nullable();
        });
        $schema->create('sebutan_desa', function (Blueprint $table) {
            $table->integer('id');
            $table->string('sebutan_desa');
        });
        $migration = require database_path('migrations/2026_12_30_000000_create_alokasi_laba_desa_table.php');
        $migration->up();
    }

    private function rekening(string $kode, string $nama, string $lev1 = '2', ?string $nonaktif = null): void
    {
        DB::table('rekening_1')->insert([
            'parent_id' => null,
            'lev1' => $lev1,
            'lev2' => $lev1 === '2' ? '1' : null,
            'lev3' => $lev1 === '2' ? '4' : null,
            'lev4' => $lev1 === '2' ? substr($kode, -1) : null,
            'kode_akun' => $kode,
            'nama_akun' => $nama,
            'jenis_mutasi' => $lev1 === '2' ? 'kredit' : 'debit',
            'tgl_nonaktif' => $nonaktif,
        ]);
    }

    private function saldo(string $id, string $kode, int $tahun, int $bulan, float $debit, float $kredit): void
    {
        DB::table('saldo_1')->insert([
            'id' => $id,
            'kode_akun' => $kode,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'debit' => $debit,
            'kredit' => $kredit,
        ]);
    }

    private function alokasiDesa(string $kdKec, string $kdDesa, string $kodeAkun, int $tahun, float $nominal): void
    {
        $now = date('Y-m-d H:i:s');
        DB::table('alokasi_laba_desa')->insert([
            'kd_kec' => $kdKec,
            'kd_desa' => $kdDesa,
            'kode_akun' => $kodeAkun,
            'tahun' => $tahun,
            'nominal' => $nominal,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function seedShard(bool $denganAkunBagianDesa = true, bool $denganDistractor = true): void
    {
        // Laba/Rugi tahun 2025 (ditampilkan pada laporan alokasi tahun 2026): surplus 4.500 - 1.000 = 3.500.
        $this->rekening('4.1.01.01', 'Pendapatan Jasa', '4');
        $this->saldo('410101202500', '4.1.01.01', 2025, 0, 0, 4500);
        $this->rekening('5.1.01.01', 'Biaya Operasional', '5');
        $this->saldo('510101202500', '5.1.01.01', 2025, 0, 1000, 0);

        // Akun COA 2.1.04.xx (sama dengan form input): nama dari rekening, nominal dari saldo kode akun.
        $this->rekening('2.1.04.01', 'Kegiatan sosial kemasyarakatan dan bantu RTM');
        $this->rekening('2.1.04.02', $denganAkunBagianDesa ? 'Utang Laba Bagian Desa' : 'Pengembangan kapasitas kelompok SPP/UEP');
        $this->rekening('2.1.04.03', 'Pelatihan masyarakat dan kelompok pemanfaat umum');
        $this->rekening('2.1.04.05', 'Utang Laba untuk Peningkatan Kapasitas');
        $this->rekening('2.1.04.06', 'Utang Laba untuk Dana Sosial');
        $this->saldo('210401202600', '2.1.04.01', 2026, 0, 0, 150);
        $this->saldo('210402202600', '2.1.04.02', 2026, 0, 0, 250);
        $this->saldo('210403202600', '2.1.04.03', 2026, 0, 0, 300);
        $this->saldo('210405202600', '2.1.04.05', 2026, 0, 0, 250);
        $this->saldo('210406202600', '2.1.04.06', 2026, 0, 0, 150);

        // Distractor: 2.1.05.xx hanya Utang Jangka Pendek Lainnya dan tidak pernah diinput di alokasi laba.
        if ($denganDistractor) {
            $this->rekening('2.1.05.01', 'Utang Jangka Pendek Lainnya');
            $this->saldo('210501202600', '2.1.05.01', 2026, 0, 0, 777);
        }

        // Saldo lama per kecamatan (posisi 1-6). Posisi 1-3 tidak boleh tampil hardcoded;
        // posisi 4-6 tetap menjadi bagian LABA DITAHAN.
        foreach ([1 => 111, 2 => 222, 3 => 333, 4 => 1000, 5 => 150, 6 => 50] as $urut => $nilai) {
            $this->saldo('330819202600'.$urut, '33.08.19', 2026, 0, 0, $nilai);
        }

        DB::table('sebutan_desa')->insert(['id' => 1, 'sebutan_desa' => 'Desa']);
        DB::table('desa')->insert([
            ['kd_desa' => '2001', 'kode_desa' => '33.08.19.2001', 'kd_kec' => '33.08.19', 'nama_desa' => 'Tembelanggunung', 'sebutan' => 1],
            ['kd_desa' => '2002', 'kode_desa' => '33.08.19.2002', 'kd_kec' => '33.08.19', 'nama_desa' => 'Pamutuh', 'sebutan' => 1],
            ['kd_desa' => '3001', 'kode_desa' => '33.08.20.3001', 'kd_kec' => '33.08.20', 'nama_desa' => 'Desa Kecamatan Lain', 'sebutan' => 1],
        ]);

        if ($denganAkunBagianDesa) {
            $this->alokasiDesa('33.08.19', '2001', '2.1.04.02', 2026, 100);
            $this->alokasiDesa('33.08.19', '2002', '2.1.04.02', 2026, 150);
        }
    }

    private function renderAlokasiLaba(): string
    {
        $controller = new PelaporanController();
        $method = (new ReflectionClass($controller))->getMethod('alokasi_laba');
        $method->setAccessible(true);

        return $method->invoke($controller, [
            'tahun' => 2026,
            'tgl_kondisi' => '2026-01-01',
            'type' => 'html',
            'kec' => (object) ['id' => '1', 'kd_kec' => '33.08.19'],
            'tanda_tangan' => '',
            'logo' => '',
            'nama_lembaga' => 'BUMDesma Demo',
            'nama_kecamatan' => 'Kecamatan Demo',
            'nomor_usaha' => 'SK Demo',
            'info' => 'Alamat Demo',
        ]);
    }

    private function teks(string $html): string
    {
        return preg_replace('/\s+/', ' ', strip_tags($html));
    }

    private function bagian(string $teks, string $awal, string $akhir): string
    {
        $this->assertMatchesRegularExpression('/'.preg_quote($awal, '/').'(.*?)'.preg_quote($akhir, '/').'/s', $teks);
        preg_match('/'.preg_quote($awal, '/').'(.*?)'.preg_quote($akhir, '/').'/s', $teks, $match);

        return $match[1];
    }

    public function test_laporan_alokasi_laba_sesuai_input_2_1_04_dan_breakdown_desa(): void
    {
        $this->seedShard(true, true);

        $teks = $this->teks($this->renderAlokasiLaba());

        // Item 2.1.04.xx: nama dari rekening COA dan nominal dari saldo kode akun (sama dengan input).
        $this->assertStringContainsString('Kegiatan sosial kemasyarakatan dan bantu RTM Rp. 150.00', $teks);
        $this->assertStringContainsString('Utang Laba Bagian Desa Rp. 250.00', $teks);
        $this->assertStringContainsString('Pelatihan masyarakat dan kelompok pemanfaat umum Rp. 300.00', $teks);
        $this->assertStringContainsString('Utang Laba untuk Peningkatan Kapasitas Rp. 250.00', $teks);
        $this->assertStringContainsString('Utang Laba untuk Dana Sosial Rp. 150.00', $teks);
        $this->assertStringNotContainsString('bantuan RTM', $teks);
        $this->assertStringNotContainsString('Pelatihan masyarakat, dan', $teks);

        // Pos 1-3 lama (saldo_calk kode kecamatan) tidak lagi ditampilkan sebagai item hardcoded.
        $this->assertStringNotContainsString('Rp. 111.00', $teks);
        $this->assertStringNotContainsString('Rp. 222.00', $teks);
        $this->assertStringNotContainsString('Rp. 333.00', $teks);

        // 2.1.05.xx (Utang Jangka Pendek Lainnya) tidak diambil lagi sebagai section Laba Bagian Desa.
        $this->assertStringNotContainsString('Utang Jangka Pendek Lainnya', $teks);
        $this->assertStringNotContainsString('Rp. 777.00', $teks);

        // Breakdown per-desa dari alokasi_laba_desa + nama desa, berada di blok Alokasi Laba Usaha.
        $blok_alokasi = $this->bagian($teks, 'Alokasi Laba Usaha', 'LABA DITAHAN');
        $this->assertStringContainsString('Utang Laba Bagian Desa Rp. 250.00 Tembelanggunung Rp. 100.00 Pamutuh Rp. 150.00', $blok_alokasi);
        $this->assertStringNotContainsString('Desa Kecamatan Lain', $blok_alokasi);
        $this->assertSame(1, substr_count($teks, 'Laba Bagian Desa'), 'Hanya nama akun Utang Laba Bagian Desa, tanpa section Laba Bagian Desa terpisah.');
        $this->assertStringNotContainsString('Bagian Desa Tembelanggunung', $teks);

        // Jumlah alokasi = 150+250+300+250+150 = 1.100; laba ditahan = 1.000+150+50 = 1.200.
        $this->assertStringContainsString('Jumlah Rp. 1,100.00', $blok_alokasi);
        $this->assertStringContainsString('Penambahan Modal DBM Rp. 1,000.00', $teks);
        $this->assertStringContainsString('Penambahan Investasi Usaha Rp. 150.00', $teks);
        $this->assertStringContainsString('Pendirian Unit Usaha Rp. 50.00', $teks);
        $this->assertStringContainsString('LABA DITAHAN Penambahan Modal DBM Rp. 1,000.00', $teks);
        $this->assertStringContainsString('Jumlah Rp. 1,200.00', $teks);

        // Total = 1.100 (2.1.04.xx) + 1.200 (laba ditahan) = 2.300.
        $this->assertStringContainsString('Total Alokasi Laba Usaha Rp. 2,300.00', $teks);
        $this->assertSame(2, substr_count($teks, 'Jumlah'));
    }

    public function test_tanpa_akun_utang_laba_bagian_desa_tidak_ada_breakdown_palsu(): void
    {
        $this->seedShard(false, true);

        $teks = $this->teks($this->renderAlokasiLaba());

        $this->assertStringNotContainsString('Utang Laba Bagian Desa', $teks);
        $this->assertStringNotContainsString('Tembelanggunung', $teks);
        $this->assertStringNotContainsString('Pamutuh', $teks);
        $this->assertStringNotContainsString('Rp. 9,999.00', $teks);
        $this->assertStringNotContainsString('Utang Jangka Pendek Lainnya', $teks);
        $this->assertStringNotContainsString('Rp. 777.00', $teks);

        // Alokasi Laba Usaha & Laba Ditahan tetap dari kode akun, jumlah konsisten.
        $this->assertStringContainsString('Kegiatan sosial kemasyarakatan dan bantu RTM Rp. 150.00', $teks);
        $this->assertStringContainsString('Pengembangan kapasitas kelompok SPP/UEP Rp. 250.00', $teks);
        $this->assertStringContainsString('Jumlah Rp. 1,100.00', $teks);
        $this->assertStringContainsString('Jumlah Rp. 1,200.00', $teks);
        $this->assertStringContainsString('Total Alokasi Laba Usaha Rp. 2,300.00', $teks);
        $this->assertSame(2, substr_count($teks, 'Jumlah'));
    }

    public function test_item_mengikuti_nama_rekening_dan_saldo_secara_dinamis(): void
    {
        $this->seedShard(true, true);
        $this->rekening('2.1.04.07', 'Utang Laba untuk Cadangan Khusus');
        $this->saldo('210407202600', '2.1.04.07', 2026, 0, 0, 75);
        $this->rekening('2.1.04.08', 'Utang Laba Akun Nonaktif', '2', '2025-01-01');
        $this->saldo('210408202600', '2.1.04.08', 2026, 0, 0, 99);
        $this->rekening('2.1.05.03', 'Utang Jangka Pendek Nonaktif', '2', '2025-01-01');
        $this->saldo('210503202600', '2.1.05.03', 2026, 0, 0, 88);

        $teks = $this->teks($this->renderAlokasiLaba());

        $this->assertStringContainsString('Utang Laba untuk Cadangan Khusus Rp. 75.00', $teks);
        $this->assertStringNotContainsString('Utang Laba Akun Nonaktif', $teks);
        $this->assertStringNotContainsString('Rp. 99.00', $teks);
        $this->assertStringNotContainsString('Utang Jangka Pendek Nonaktif', $teks);
        $this->assertStringNotContainsString('Rp. 88.00', $teks);
        $this->assertStringContainsString('Jumlah Rp. 1,175.00', $teks);
        $this->assertStringContainsString('Total Alokasi Laba Usaha Rp. 2,375.00', $teks);
    }

    public function test_saldo_dan_breakdown_hanya_dari_tahun_laporan_bulan_nol(): void
    {
        $this->seedShard(true, true);
        $this->saldo('210401202500', '2.1.04.01', 2025, 0, 0, 12345);
        $this->saldo('210401202601', '2.1.04.01', 2026, 1, 0, 54321);
        $this->alokasiDesa('33.08.19', '2001', '2.1.04.02', 2025, 4321);
        $this->alokasiDesa('33.08.19', '2002', '2.1.04.02', 2025, 6543);
        $this->alokasiDesa('33.08.20', '3001', '2.1.04.02', 2026, 7654);
        $this->alokasiDesa('33.08.19', '2001', '2.1.04.01', 2026, 8765);

        $teks = $this->teks($this->renderAlokasiLaba());

        $this->assertStringContainsString('Utang Laba Bagian Desa Rp. 250.00 Tembelanggunung Rp. 100.00 Pamutuh Rp. 150.00', $teks);
        $this->assertStringNotContainsString('Rp. 12,345.00', $teks);
        $this->assertStringNotContainsString('Rp. 54,321.00', $teks);
        $this->assertStringNotContainsString('Rp. 4,321.00', $teks);
        $this->assertStringNotContainsString('Rp. 6,543.00', $teks);
        $this->assertStringNotContainsString('Rp. 7,654.00', $teks);
        $this->assertStringNotContainsString('Rp. 8,765.00', $teks);
        $this->assertStringNotContainsString('Desa Kecamatan Lain', $teks);
        $this->assertStringContainsString('Total Alokasi Laba Usaha Rp. 2,300.00', $teks);
    }

    public function test_akun_utang_laba_bagian_desa_dikenali_dari_nama_bukan_kode(): void
    {
        $this->seedShard(false, true);
        $this->rekening('2.1.04.04', 'Utang Laba Bagian Desa');
        $this->saldo('210404202600', '2.1.04.04', 2026, 0, 0, 60);
        // Breakdown hanya untuk kode 2.1.04.04 (akun yang namanya cocok), bukan 2.1.04.02.
        $this->alokasiDesa('33.08.19', '2001', '2.1.04.04', 2026, 25);
        $this->alokasiDesa('33.08.19', '2002', '2.1.04.04', 2026, 35);
        $this->alokasiDesa('33.08.19', '2001', '2.1.04.02', 2026, 999);

        $teks = $this->teks($this->renderAlokasiLaba());

        $this->assertStringContainsString('Pengembangan kapasitas kelompok SPP/UEP Rp. 250.00', $teks);
        $this->assertStringContainsString('Utang Laba Bagian Desa Rp. 60.00 Tembelanggunung Rp. 25.00 Pamutuh Rp. 35.00', $teks);
        $this->assertStringNotContainsString('Rp. 999.00', $teks);
        $this->assertStringNotContainsString('Utang Jangka Pendek Lainnya', $teks);
        $this->assertStringContainsString('Jumlah Rp. 1,160.00', $teks);
        $this->assertStringContainsString('Total Alokasi Laba Usaha Rp. 2,360.00', $teks);
    }
}
