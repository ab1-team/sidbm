<?php

namespace Tests\Feature;

use App\Http\Controllers\PelaporanController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\TestCase;

class SimpanAlokasiLabaRekeningTest extends TestCase
{
    private const LOKASI = 1;
    private const KEC = '33.08.19';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'tenant.suffix' => '_'.self::LOKASI,
            'tenant.is_kab' => false,
            'database.default' => 'alokasi_simpan_test',
            'database.connections.alokasi_simpan_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
        ]);
        DB::purge('alokasi_simpan_test');

        $schema = Schema::connection('alokasi_simpan_test');

        $schema->create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('uname')->nullable();
            $table->string('pass')->nullable();
            $table->integer('lokasi');
            $table->string('remember_token')->nullable();
        });

        $schema->create('kecamatan', function (Blueprint $table) {
            $table->increments('id');
            $table->string('kd_kec');
            $table->date('tgl_pakai')->nullable();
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

        $schema->create('admin_invoice', function (Blueprint $table) {
            $table->increments('idv');
            $table->integer('lokasi');
            $table->string('status');
            $table->integer('jenis_pembayaran')->nullable();
            $table->string('tgl_invoice')->nullable();
        });

        $schema->create('admin_jenis_pembayaran', function (Blueprint $table) {
            $table->increments('id');
            $table->string('nama_jp')->nullable();
        });

        $schema->create('whatsapp', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('lokasi')->nullable();
            $table->string('nama')->nullable();
            $table->string('instance_name')->nullable();
            $table->string('status')->nullable();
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
        $this->seedBase();
        $this->actingAs(User::on('alokasi_simpan_test')->findOrFail(1));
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

    private function rekening(string $kode, string $nama, string $lev1 = '2', ?string $nonaktif = null): void
    {
        DB::table('rekening_'.self::LOKASI)->insert([
            'parent_id' => null,
            'lev1' => $lev1,
            'lev2' => $lev1 === '2' ? '1' : ($lev1 === '3' ? '2' : null),
            'lev3' => $lev1 === '2' ? '4' : ($lev1 === '3' ? '1' : null),
            'lev4' => $lev1 === '2' ? substr($kode, -1) : ($lev1 === '3' ? '1' : null),
            'kode_akun' => $kode,
            'nama_akun' => $nama,
            'jenis_mutasi' => in_array($lev1, ['2', '3', '4']) ? 'kredit' : 'debit',
            'tgl_nonaktif' => $nonaktif,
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

    private function seedBase(): void
    {
        DB::table('users')->insert(['id' => 1, 'name' => 'Uji Alokasi', 'lokasi' => self::LOKASI]);
        DB::table('kecamatan')->insert(['id' => self::LOKASI, 'kd_kec' => self::KEC, 'tgl_pakai' => '2018-01-01']);
        DB::table('sebutan_desa')->insert(['id' => 1, 'sebutan_desa' => 'Desa']);
        DB::table('desa')->insert([
            ['kd_desa' => '2001', 'kode_desa' => '33.08.19.2001', 'kd_kec' => self::KEC, 'nama_desa' => 'Tembelanggunung', 'sebutan' => 1],
            ['kd_desa' => '2002', 'kode_desa' => '33.08.19.2002', 'kd_kec' => self::KEC, 'nama_desa' => 'Pamutuh', 'sebutan' => 1],
            ['kd_desa' => '3001', 'kode_desa' => '33.08.20.3001', 'kd_kec' => '33.08.20', 'nama_desa' => 'Desa Kecamatan Lain', 'sebutan' => 1],
        ]);

        // Akun 2.1.04.* dinamis; nama_akun "Utang Laba Bagian Desa" ada di 2.1.04.02.
        $this->rekening('2.1.04.01', 'Kegiatan sosial kemasyarakatan dan bantuan RTM');
        $this->rekening('2.1.04.02', 'Utang Laba Bagian Desa');
        $this->rekening('2.1.04.03', 'Pelatihan masyarakat dan kelompok pemanfaat umum');
        $this->rekening('2.1.04.05', 'Utang Laba untuk Peningkatan Kapasitas');
        $this->rekening('2.1.04.06', 'Utang Laba untuk Dana Sosial');
        $this->rekening('2.1.04.07', 'Utang Laba untuk Cadangan Khusus');
        $this->rekening('2.1.04.08', 'Utang Laba Akun Nonaktif', '2', '2025-01-01');
        $this->rekening('3.2.01.01', 'Laba Ditahan', '3');
        $this->rekening('4.1.01.01', 'Pendapatan Jasa', '4');
        $this->rekening('5.1.01.01', 'Biaya Operasional', '5');

        // Laba/Rugi tahun 2025 = 3.500.
        $this->saldo('410101202500', '4.1.01.01', 2025, 0, 0, 3500);

        // Saldo kecamatan lama posisi 1-6: posisi > 3 adalah LABA DITAHAN.
        foreach ([1 => 111, 2 => 222, 3 => 333, 4 => 1000, 5 => 150, 6 => 50] as $urut => $nilai) {
            $this->saldo(str_replace('.', '', self::KEC).'2025'.str_pad((string) $urut, 3, '0', STR_PAD_LEFT), self::KEC, 2025, 0, 0, $nilai);
        }
    }

    private function payloadDefault(): array
    {
        return [
            'tgl_kondisi' => '2025-12-31',
            'tgl_mad' => '02/01/2026',
            'surplus' => '3500',
            'alokasi' => [
                '2.1.04.01' => '150.00',
                '2.1.04.02' => '999.00',
                '2.1.04.03' => '300.00',
                '2.1.04.05' => '250.00',
                '2.1.04.06' => '150.00',
                '2.1.04.07' => '0.00',
                '2.1.04.08' => '999.00',
            ],
            'desa' => [
                '2001' => '200.00',
                '2002' => '300.00',
                '3001' => '999.00',
            ],
            'laba_ditahan' => [
                4 => '2,000.00',
                5 => '100.00',
                6 => '50.00',
            ],
        ];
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
            'kec' => (object) ['id' => (string) self::LOKASI, 'kd_kec' => self::KEC],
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

    public function test_form_alokasi_laba_dinamis_dan_bagian_desa_tanpa_hardcode(): void
    {
        $response = $this->post('/transaksi/tutup_buku', [
            'tahun' => 2025,
            'tgl_pakai' => '2018-01-01',
            'pembagian_laba' => 'true',
        ]);
        $response->assertOk()->assertViewIs('transaksi.tutup_buku.tutup_buku');
        $html = $response->getContent();

        // Akun 2.1.04.* dirender dinamis dari rekening (nama & kode dari tabel rekening).
        $this->assertStringContainsString('name="alokasi[2.1.04.01]"', $html);
        $this->assertStringContainsString('name="alokasi[2.1.04.03]"', $html);
        $this->assertStringContainsString('name="alokasi[2.1.04.05]"', $html);
        $this->assertStringContainsString('name="alokasi[2.1.04.06]"', $html);
        $this->assertStringContainsString('name="alokasi[2.1.04.07]"', $html);
        $this->assertStringContainsString('Utang Laba untuk Peningkatan Kapasitas', $html);
        $this->assertStringContainsString('Utang Laba untuk Cadangan Khusus', $html);
        $this->assertStringNotContainsString('alokasi[2.1.04.08]', $html);
        $this->assertStringNotContainsString('Utang Laba Akun Nonaktif', $html);

        // Akun Utang Laba Bagian Desa tampil dengan breakdown desa, bukan input nominal akun.
        $this->assertStringContainsString('Utang Laba Bagian Desa', $html);
        $this->assertStringNotContainsString('name="alokasi[2.1.04.02]"', $html);
        $this->assertStringContainsString('name="desa[2001]"', $html);
        $this->assertStringContainsString('name="desa[2002]"', $html);
        $this->assertStringNotContainsString('name="desa[3001]"', $html);
        $this->assertMatchesRegularExpression('/Bagian\s+Desa\s+Tembelanggunung/', $html);
        $this->assertMatchesRegularExpression('/Bagian\s+Desa\s+Pamutuh/', $html);

        // Input lama hardcoded masyarakat/total sudah tidak ada.
        $this->assertStringNotContainsString('name="masyarakat[', $html);
        $this->assertStringNotContainsString('total_laba_bagian_masyarakat', $html);
        $this->assertStringNotContainsString('total_laba_bagian_desa', $html);
        $this->assertStringNotContainsString('total_laba_bagian_penyerta_modal', $html);

        // LABA DITAHAN dipertahankan seperti sebelumnya.
        $this->assertStringContainsString('Laba Ditahan', $html);
        $this->assertStringContainsString('name="laba_ditahan"', $html);
        $this->assertStringContainsString('name="laba_ditahan[4]"', $html);
        $this->assertStringContainsString('name="laba_ditahan[5]"', $html);
        $this->assertStringContainsString('name="laba_ditahan[6]"', $html);
        $this->assertStringContainsString('Penambahan Modal DBM', $html);
        $this->assertStringContainsString('Penambahan Investasi Usaha', $html);
        $this->assertStringContainsString('Pendirian Unit Usaha', $html);
        $this->assertStringContainsString('data-id="total_laba_ditahan"', $html);
        $this->assertMatchesRegularExpression('/id="4"[^>]*laba_ditahan[^>]*readonly/', $html);
    }

    public function test_form_dan_simpan_mengenali_akun_bagian_desa_dari_nama_bukan_kode(): void
    {
        DB::table('rekening_'.self::LOKASI)->where('kode_akun', '2.1.04.02')->update([
            'nama_akun' => 'Pengembangan kapasitas kelompok SPP/UEP',
        ]);
        $this->rekening('2.1.04.04', 'Utang Laba Bagian Desa');

        $form = $this->post('/transaksi/tutup_buku', [
            'tahun' => 2025,
            'tgl_pakai' => '2018-01-01',
            'pembagian_laba' => 'true',
        ]);
        $form->assertOk();
        $html = $form->getContent();

        $this->assertStringNotContainsString('name="alokasi[2.1.04.04]"', $html);
        $this->assertStringContainsString('name="alokasi[2.1.04.02]"', $html);
        $this->assertStringContainsString('name="desa[2001]"', $html);
        $this->assertStringContainsString('name="desa[2002]"', $html);

        $payload = $this->payloadDefault();
        $payload['alokasi']['2.1.04.04'] = '999.00';
        $payload['alokasi']['2.1.04.02'] = '55.00';
        $payload['desa'] = ['2001' => '25.00', '2002' => '35.00'];
        $payload['laba_ditahan'] = [4 => '3,385.00', 5 => '0.00', 6 => '0.00'];

        $response = $this->postJson('/transaksi/simpan_laba', $payload);
        $response->assertOk()->assertJsonPath('success', true);

        $this->assertEquals(55.0, (float) DB::table('saldo_'.self::LOKASI)->where('id', '210402202600')->value('kredit'));
        $this->assertEquals(60.0, (float) DB::table('saldo_'.self::LOKASI)->where('id', '210404202600')->value('kredit'));

        $rows = DB::table('alokasi_laba_desa')->where('kode_akun', '2.1.04.04')->where('tahun', 2026)->orderBy('kd_desa')->get();
        $this->assertCount(2, $rows);
        $this->assertEquals(['2001' => 25.0, '2002' => 35.0], [
            '2001' => (float) $rows[0]->nominal,
            '2002' => (float) $rows[1]->nominal,
        ]);
        $this->assertSame(0, DB::table('alokasi_laba_desa')->where('kode_akun', '2.1.04.02')->count());

        // Laporan mengikuti nama akun: 2.1.04.04 (Utang Laba Bagian Desa) + breakdown desa 25/35 = 60,
        // sedangkan 2.1.04.02 tampil sebagai akun biasa dengan nominal 55.
        $teks = $this->teks($this->renderAlokasiLaba());
        $this->assertStringContainsString('Pengembangan kapasitas kelompok SPP/UEP Rp. 55.00', $teks);
        $this->assertStringContainsString('Utang Laba Bagian Desa Rp. 60.00 Tembelanggunung Rp. 25.00 Pamutuh Rp. 35.00', $teks);
    }

    public function test_simpan_alokasi_laba_dinamis_memakai_sum_desa_dan_tabel_terpisah(): void
    {
        $payload = $this->payloadDefault();
        $response = $this->postJson('/transaksi/simpan_laba', $payload);
        $response->assertOk()->assertJsonPath('success', true);
        $response->assertJsonPath('msg', 'Alokasi Pembagian Laba tahun 2025 berhasil.');

        // Nominal per akun 2.1.04.* masuk ke saldo akun masing-masing.
        foreach ([
            '210401202600' => 150.0,
            '210402202600' => 500.0, // SUM desa 200 + 300, bukan input alokasi[2.1.04.02] = 999.
            '210403202600' => 300.0,
            '210405202600' => 250.0,
            '210406202600' => 150.0,
            '210407202600' => 0.0,
        ] as $id => $kredit) {
            $this->assertEquals($kredit, (float) DB::table('saldo_'.self::LOKASI)->where('id', $id)->value('kredit'), $id);
        }
        $this->assertNull(DB::table('saldo_'.self::LOKASI)->where('id', '210408202600')->first());

        // 3.2.01.01 menerima total alokasi 1.350 + laba ditahan 2.150 = 3.500.
        $this->assertEquals(3500.0, (float) DB::table('saldo_'.self::LOKASI)->where('id', '320101202600')->value('kredit'));

        // Nominal desa tidak masuk saldo/jurnal per desa.
        $this->assertSame(0, DB::table('saldo_'.self::LOKASI)->where('kode_akun', '33.08.19.2001')->count());
        $this->assertSame(0, DB::table('saldo_'.self::LOKASI)->where('kode_akun', '33.08.19.2002')->count());

        // Nominal per desa tersimpan terpisah dengan periode, akun, nominal, timestamps.
        $rows = DB::table('alokasi_laba_desa')
            ->where('kd_kec', self::KEC)
            ->where('kode_akun', '2.1.04.02')
            ->where('tahun', 2026)
            ->orderBy('kd_desa')
            ->get();
        $this->assertCount(2, $rows);
        $this->assertSame('2001', $rows[0]->kd_desa);
        $this->assertEquals(200.0, (float) $rows[0]->nominal);
        $this->assertSame('2002', $rows[1]->kd_desa);
        $this->assertEquals(300.0, (float) $rows[1]->nominal);
        $this->assertNotNull($rows[0]->created_at);
        $this->assertNotNull($rows[0]->updated_at);
        $this->assertSame(2, DB::table('alokasi_laba_desa')->count());

        // Jurnal: satu baris per akun 2.1.04.* aktif; tidak ada jurnal per desa.
        $trx = DB::table('transaksi_'.self::LOKASI)->whereNull('deleted_at')->orderBy('rekening_kredit')->get();
        $this->assertCount(5, $trx);
        foreach ($trx as $row) {
            $this->assertSame('3.2.01.01', $row->rekening_debit);
            $this->assertSame('2026-01-02', $row->tgl_transaksi);
        }
        $trxPerAkun = $trx->pluck('jumlah', 'rekening_kredit')->map(fn ($v) => (float) $v)->all();
        $this->assertEquals([
            '2.1.04.01' => 150.0,
            '2.1.04.02' => 500.0,
            '2.1.04.03' => 300.0,
            '2.1.04.05' => 250.0,
            '2.1.04.06' => 150.0,
        ], $trxPerAkun);
        $this->assertSame(1, DB::table('transaksi_'.self::LOKASI)->whereNull('deleted_at')->where('rekening_kredit', '2.1.04.02')->count());
        $this->assertSame(0, DB::table('transaksi_'.self::LOKASI)->where('keterangan_transaksi', 'LIKE', 'Alokasi laba bagian%')->count());

        // LABA DITAHAN: saldo kecamatan posisi 4-6 tahun 2026 ditulis seperti mekanisme sebelumnya.
        foreach ([4 => 2000.0, 5 => 100.0, 6 => 50.0] as $urut => $nilai) {
            $id = str_replace('.', '', self::KEC).'2026'.str_pad((string) $urut, 3, '0', STR_PAD_LEFT);
            $this->assertEquals($nilai, (float) DB::table('saldo_'.self::LOKASI)->where('id', $id)->value('kredit'), $id);
        }
        foreach ([1, 2, 3] as $urut) {
            $id = str_replace('.', '', self::KEC).'2026'.str_pad((string) $urut, 3, '0', STR_PAD_LEFT);
            $this->assertEquals(0.0, (float) DB::table('saldo_'.self::LOKASI)->where('id', $id)->value('kredit'), $id);
        }

        // Laporan Alokasi Laba membaca hasil input baru per akun 2.1.04.*.
        $teks = $this->teks($this->renderAlokasiLaba());
        $this->assertStringContainsString('Kegiatan sosial kemasyarakatan dan bantuan RTM Rp. 150.00', $teks);
        $this->assertStringContainsString('Utang Laba Bagian Desa Rp. 500.00 Tembelanggunung Rp. 200.00 Pamutuh Rp. 300.00', $teks);
        $this->assertStringContainsString('Pelatihan masyarakat dan kelompok pemanfaat umum Rp. 300.00', $teks);
        $this->assertStringContainsString('Utang Laba untuk Peningkatan Kapasitas Rp. 250.00', $teks);
        $this->assertStringContainsString('Utang Laba untuk Dana Sosial Rp. 150.00', $teks);
        $this->assertStringNotContainsString('Utang Laba Akun Nonaktif', $teks);
        $this->assertStringContainsString('Penambahan Modal DBM Rp. 2,000.00', $teks);
        $this->assertStringContainsString('Penambahan Investasi Usaha Rp. 100.00', $teks);
        $this->assertStringContainsString('Pendirian Unit Usaha Rp. 50.00', $teks);
        $this->assertStringContainsString('Jumlah Rp. 1,350.00', $teks);
        $this->assertStringContainsString('Jumlah Rp. 2,150.00', $teks);
        $this->assertStringContainsString('Total Alokasi Laba Usaha Rp. 3,500.00', $teks);

        // Simpan ulang: mengganti nominal per desa tanpa duplikasi saldo/jurnal/baris tabel.
        $payload['desa'] = ['2001' => '400.00', '2002' => '200.00'];
        $payload['alokasi']['2.1.04.01'] = '100.00';
        $payload['laba_ditahan'] = [4 => '2,000.00', 5 => '50.00', 6 => '50.00'];
        $this->postJson('/transaksi/simpan_laba', $payload)->assertOk()->assertJsonPath('success', true);

        $rows = DB::table('alokasi_laba_desa')->where('kd_kec', self::KEC)->where('tahun', 2026)->orderBy('kd_desa')->get();
        $this->assertCount(2, $rows);
        $this->assertEquals(400.0, (float) $rows[0]->nominal);
        $this->assertEquals(200.0, (float) $rows[1]->nominal);
        $this->assertEquals(600.0, (float) DB::table('saldo_'.self::LOKASI)->where('id', '210402202600')->value('kredit'));
        $this->assertEquals(100.0, (float) DB::table('saldo_'.self::LOKASI)->where('id', '210401202600')->value('kredit'));
        $this->assertSame(5, DB::table('transaksi_'.self::LOKASI)->whereNull('deleted_at')->count());
    }
}
