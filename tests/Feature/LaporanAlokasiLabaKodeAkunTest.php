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

    private function seedShard(bool $denganKodeBaru): void
    {
        // Laba/Rugi tahun 2025 (ditampilkan pada laporan alokasi tahun 2026): surplus 5.000 - 1.000 = 4.000.
        $this->rekening('4.1.01.01', 'Pendapatan Jasa', '4');
        $this->saldo('410101202500', '4.1.01.01', 2025, 0, 0, 5000);
        $this->rekening('5.1.01.01', 'Biaya Operasional', '5');
        $this->saldo('510101202500', '5.1.01.01', 2025, 0, 1000, 0);

        $this->rekening('2.1.04.01', 'Utang Laba Bagian Masyarakat');
        $this->rekening('2.1.04.02', 'Utang Laba Bagian Desa');
        $this->rekening('2.1.04.03', 'Utang Laba Bagian Penyerta Modal');

        // Sub-item masyarakat & laba ditahan (kode_akun = kd_kec 33.08.19).
        foreach ([1 => 100, 2 => 200, 3 => 300, 4 => 50, 5 => 40, 6 => 30] as $urut => $nilai) {
            $this->saldo('330819202600'.$urut, '33.08.19', 2026, 0, 0, $nilai);
        }

        DB::table('sebutan_desa')->insert(['id' => 1, 'sebutan_desa' => 'Desa']);
        DB::table('desa')->insert([
            'kd_desa' => '2001', 'kode_desa' => '33.08.19.2001', 'kd_kec' => '33.08.19',
            'nama_desa' => 'Tembelanggunung', 'sebutan' => 1,
        ]);
        $this->saldo('33081920012026'.'0', '33.08.19.2001', 2026, 0, 0, 500);

        if ($denganKodeBaru) {
            $this->rekening('2.1.04.05', 'Utang Laba untuk Peningkatan Kapasitas');
            $this->saldo('210405202600', '2.1.04.05', 2026, 0, 0, 250);
            $this->rekening('2.1.04.06', 'Utang Laba untuk Dana Sosial');
            $this->saldo('210406202600', '2.1.04.06', 2026, 0, 0, 150);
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

    public function test_item_alokasi_dari_kode_akun_rekening_dan_nominal_dari_saldo(): void
    {
        $this->seedShard(true);

        $teks = $this->teks($this->renderAlokasiLaba());

        // Item .05/.06 dari rekening_1 (edit owner) muncul dengan nama dari rekening.
        $this->assertStringContainsString('Utang Laba untuk Peningkatan Kapasitas', $teks);
        $this->assertStringContainsString('Utang Laba untuk Dana Sosial', $teks);

        // Nominal diambil dari saldo kode akun ybs, bukan hardcode.
        $this->assertStringContainsString('Rp. 250.00', $teks);
        $this->assertStringContainsString('Rp. 150.00', $teks);

        // Struktur lama tetap: masyarakat, desa, penyerta modal, laba ditahan, dan total seimbang.
        $this->assertStringContainsString('Kegiatan sosial kemasyarakatan dan bantuan RTM', $teks);
        $this->assertStringContainsString('Bagian Desa Tembelanggunung', $teks);
        // Sisa penyerta modal = 4.000 - 720 (masyarakat + ditahan) - 500 (desa) - 400 (.05 + .06).
        $this->assertStringContainsString('Rp. 2,380.00', $teks);
        $this->assertStringContainsString('Rp. 4,000.00', $teks);
    }

    public function test_fallback_shard_lama_tanpa_kode_baru_tetap_konsisten(): void
    {
        $this->seedShard(false);

        $teks = $this->teks($this->renderAlokasiLaba());

        $this->assertStringNotContainsString('Peningkatan Kapasitas', $teks);
        $this->assertStringNotContainsString('Dana Sosial', $teks);
        $this->assertStringContainsString('Kegiatan sosial kemasyarakatan dan bantuan RTM', $teks);
        $this->assertStringContainsString('Bagian Desa Tembelanggunung', $teks);
        // Sisa penyerta modal = 4.000 - 720 - 500.
        $this->assertStringContainsString('Rp. 2,780.00', $teks);
        $this->assertStringContainsString('Rp. 4,000.00', $teks);
    }

    public function test_item_mengikuti_nama_rekening_dan_saldo_secara_dinamis(): void
    {
        $this->seedShard(true);
        $this->rekening('2.1.04.07', 'Utang Laba untuk Cadangan Khusus');
        $this->saldo('210407202600', '2.1.04.07', 2026, 0, 0, 75);
        $this->rekening('2.1.04.08', 'Utang Laba Akun Nonaktif', '2', '2025-01-01');
        $this->saldo('210408202600', '2.1.04.08', 2026, 0, 0, 99);

        $teks = $this->teks($this->renderAlokasiLaba());

        $this->assertStringContainsString('Utang Laba untuk Cadangan Khusus', $teks);
        $this->assertStringContainsString('Rp. 75.00', $teks);
        $this->assertStringNotContainsString('Utang Laba Akun Nonaktif', $teks);
        $this->assertStringNotContainsString('Rp. 99.00', $teks);
        // Total tetap seimbang dengan surplus.
        $this->assertStringContainsString('Rp. 4,000.00', $teks);
    }
}
