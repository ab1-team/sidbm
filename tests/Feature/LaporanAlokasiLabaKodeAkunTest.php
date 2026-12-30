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

        // Tabel desa lama tetap dibuat untuk membuktikan tidak ada lagi baris desa hardcoded.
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

    private function seedShard(bool $denganAkunBagianDesa): void
    {
        // Laba/Rugi tahun 2025 (ditampilkan pada laporan alokasi tahun 2026): surplus 4.500 - 1.000 = 3.500.
        $this->rekening('4.1.01.01', 'Pendapatan Jasa', '4');
        $this->saldo('410101202500', '4.1.01.01', 2025, 0, 0, 4500);
        $this->rekening('5.1.01.01', 'Biaya Operasional', '5');
        $this->saldo('510101202500', '5.1.01.01', 2025, 0, 1000, 0);

        // Akun COA 2.1.04.xx (Alokasi Laba Usaha): nama dari rekening, nominal dari saldo kode akun.
        $this->rekening('2.1.04.01', 'Kegiatan sosial kemasyarakatan dan bantu RTM');
        $this->rekening('2.1.04.02', 'Pengembangan kapasitas kelompok SPP/UEP');
        $this->rekening('2.1.04.03', 'Pelatihan masyarakat dan kelompok pemanfaat umum');
        $this->rekening('2.1.04.05', 'Utang Laba untuk Peningkatan Kapasitas');
        $this->rekening('2.1.04.06', 'Utang Laba untuk Dana Sosial');
        $this->saldo('210401202600', '2.1.04.01', 2026, 0, 0, 150);
        $this->saldo('210402202600', '2.1.04.02', 2026, 0, 0, 250);
        $this->saldo('210403202600', '2.1.04.03', 2026, 0, 0, 300);
        $this->saldo('210405202600', '2.1.04.05', 2026, 0, 0, 250);
        $this->saldo('210406202600', '2.1.04.06', 2026, 0, 0, 150);

        if ($denganAkunBagianDesa) {
            $this->rekening('2.1.05.01', 'Bagian Desa Tembelanggunung');
            $this->rekening('2.1.05.02', 'Bagian Desa Pamutuh');
            $this->saldo('210501202600', '2.1.05.01', 2026, 0, 0, 500);
            $this->saldo('210502202600', '2.1.05.02', 2026, 0, 0, 700);
        }

        // Saldo lama per kecamatan (posisi 1-6). Posisi 1-3 tidak boleh lagi tampil hardcoded;
        // posisi 4-6 tetap menjadi bagian LABA DITAHAN.
        foreach ([1 => 111, 2 => 222, 3 => 333, 4 => 1000, 5 => 150, 6 => 50] as $urut => $nilai) {
            $this->saldo('330819202600'.$urut, '33.08.19', 2026, 0, 0, $nilai);
        }

        // Data desa lama dengan saldo sendiri: tidak boleh dipakai untuk baris Laba Bagian Desa.
        DB::table('sebutan_desa')->insert(['id' => 1, 'sebutan_desa' => 'Desa']);
        DB::table('desa')->insert([
            'kd_desa' => '2001', 'kode_desa' => '33.08.19.2001', 'kd_kec' => '33.08.19',
            'nama_desa' => 'Tembelanggunung', 'sebutan' => 1,
        ]);
        $this->saldo('330819200120260', '33.08.19.2001', 2026, 0, 0, 9999);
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

    public function test_alokasi_laba_usaha_dan_laba_bagian_desa_murni_dari_rekening(): void
    {
        $this->seedShard(true);

        $teks = $this->teks($this->renderAlokasiLaba());

        // Item 2.1.04.xx: nama dari rekening COA (bukan title_form hardcoded), nominal dari saldo kode akun.
        $this->assertStringContainsString('Kegiatan sosial kemasyarakatan dan bantu RTM Rp. 150.00', $teks);
        $this->assertStringContainsString('Pengembangan kapasitas kelompok SPP/UEP Rp. 250.00', $teks);
        $this->assertStringContainsString('Pelatihan masyarakat dan kelompok pemanfaat umum Rp. 300.00', $teks);
        $this->assertStringContainsString('Utang Laba untuk Peningkatan Kapasitas Rp. 250.00', $teks);
        $this->assertStringContainsString('Utang Laba untuk Dana Sosial Rp. 150.00', $teks);
        $this->assertStringNotContainsString('bantuan RTM', $teks);
        $this->assertStringNotContainsString('Pelatihan masyarakat, dan', $teks);

        // Pos 1-3 lama (saldo_calk kode kecamatan) tidak lagi ditampilkan sebagai item hardcoded.
        $this->assertStringNotContainsString('Rp. 111.00', $teks);
        $this->assertStringNotContainsString('Rp. 222.00', $teks);
        $this->assertStringNotContainsString('Rp. 333.00', $teks);

        // Item 2.1.05.xx: nama & saldo dari rekening per kode akun, bukan loop desa/saldo desa.
        $this->assertStringContainsString('Bagian Desa Tembelanggunung Rp. 500.00', $teks);
        $this->assertStringContainsString('Bagian Desa Pamutuh Rp. 700.00', $teks);
        $this->assertStringNotContainsString('Rp. 9,999.00', $teks);

        // Tanpa total "Laba Bagian Desa": blok desa tidak punya baris Jumlah.
        $blok_desa = $this->bagian($teks, 'Laba Bagian Desa', 'LABA DITAHAN');
        $this->assertStringContainsString('Bagian Desa Tembelanggunung Rp. 500.00', $blok_desa);
        $this->assertStringContainsString('Bagian Desa Pamutuh Rp. 700.00', $blok_desa);
        $this->assertStringNotContainsString('Jumlah', $blok_desa);

        // Jumlah alokasi = 150+250+300+250+150 = 1.100; laba ditahan = 1.000+150+50 = 1.200.
        $blok_alokasi = $this->bagian($teks, 'Alokasi Laba Usaha', 'Laba Bagian Desa');
        $this->assertStringContainsString('Jumlah Rp. 1,100.00', $blok_alokasi);
        $this->assertStringContainsString('Penambahan Modal DBM Rp. 1,000.00', $teks);
        $this->assertStringContainsString('Penambahan Investasi Usaha Rp. 150.00', $teks);
        $this->assertStringContainsString('Pendirian Unit Usaha Rp. 50.00', $teks);
        $this->assertStringContainsString('LABA DITAHAN Penambahan Modal DBM Rp. 1,000.00', $teks);
        $this->assertStringContainsString('Jumlah Rp. 1,200.00', $teks);

        // Total = 1.100 (2.1.04.xx) + 1.200 (2.1.05.xx) + 1.200 (laba ditahan) = 3.500 = surplus.
        $this->assertStringContainsString('Total Alokasi Laba Usaha Rp. 3,500.00', $teks);
        $this->assertSame(2, substr_count($teks, 'Jumlah'));
    }

    public function test_fallback_shard_tanpa_akun_2_1_05_tidak_membuat_baris_palsu(): void
    {
        $this->seedShard(false);

        $teks = $this->teks($this->renderAlokasiLaba());

        // Walau tabel desa & saldo desa lama ada, tanpa akun COA 2.1.05.xx tidak ada baris Laba Bagian Desa.
        $this->assertStringNotContainsString('Laba Bagian Desa', $teks);
        $this->assertStringNotContainsString('Bagian Desa Tembelanggunung', $teks);
        $this->assertStringNotContainsString('Rp. 9,999.00', $teks);

        // Alokasi Laba Usaha & Laba Ditahan tetap dari kode akun, jumlah konsisten.
        $this->assertStringContainsString('Kegiatan sosial kemasyarakatan dan bantu RTM Rp. 150.00', $teks);
        $this->assertStringContainsString('Jumlah Rp. 1,100.00', $teks);
        $this->assertStringContainsString('Jumlah Rp. 1,200.00', $teks);
        $this->assertStringContainsString('Total Alokasi Laba Usaha Rp. 2,300.00', $teks);
        $this->assertSame(2, substr_count($teks, 'Jumlah'));
    }

    public function test_item_mengikuti_nama_rekening_dan_saldo_secara_dinamis(): void
    {
        $this->seedShard(true);
        $this->rekening('2.1.04.07', 'Utang Laba untuk Cadangan Khusus');
        $this->saldo('210407202600', '2.1.04.07', 2026, 0, 0, 75);
        $this->rekening('2.1.04.08', 'Utang Laba Akun Nonaktif', '2', '2025-01-01');
        $this->saldo('210408202600', '2.1.04.08', 2026, 0, 0, 99);
        $this->rekening('2.1.05.03', 'Bagian Desa Nonaktif', '2', '2025-01-01');
        $this->saldo('210503202600', '2.1.05.03', 2026, 0, 0, 88);

        $teks = $this->teks($this->renderAlokasiLaba());

        $this->assertStringContainsString('Utang Laba untuk Cadangan Khusus Rp. 75.00', $teks);
        $this->assertStringNotContainsString('Utang Laba Akun Nonaktif', $teks);
        $this->assertStringNotContainsString('Rp. 99.00', $teks);
        $this->assertStringNotContainsString('Bagian Desa Nonaktif', $teks);
        $this->assertStringNotContainsString('Rp. 88.00', $teks);
        $this->assertStringContainsString('Jumlah Rp. 1,175.00', $teks);
        $this->assertStringContainsString('Total Alokasi Laba Usaha Rp. 3,575.00', $teks);
    }

    public function test_saldo_hanya_dari_tahun_laporan_bulan_nol(): void
    {
        $this->seedShard(true);
        $this->saldo('210501202500', '2.1.05.01', 2025, 0, 0, 12345);
        $this->saldo('210502202601', '2.1.05.02', 2026, 1, 0, 54321);

        $teks = $this->teks($this->renderAlokasiLaba());

        $this->assertStringContainsString('Bagian Desa Tembelanggunung Rp. 500.00', $teks);
        $this->assertStringContainsString('Bagian Desa Pamutuh Rp. 700.00', $teks);
        $this->assertStringNotContainsString('Rp. 12,345.00', $teks);
        $this->assertStringNotContainsString('Rp. 54,321.00', $teks);
        $this->assertStringContainsString('Total Alokasi Laba Usaha Rp. 3,500.00', $teks);
    }
}
