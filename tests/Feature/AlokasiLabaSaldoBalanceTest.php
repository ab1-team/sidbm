<?php

namespace Tests\Feature;

use App\Http\Controllers\PelaporanController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\TestCase;

class AlokasiLabaSaldoBalanceTest extends TestCase
{
    private const LOKASI = 1;
    private const KEC = '33.08.19';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'tenant.suffix' => '_'.self::LOKASI,
            'tenant.is_kab' => false,
            'database.default' => 'alokasi_balance_test',
            'database.connections.alokasi_balance_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
        ]);
        DB::purge('alokasi_balance_test');

        $schema = Schema::connection('alokasi_balance_test');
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
        $this->actingAs(User::on('alokasi_balance_test')->findOrFail(1));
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

        $this->rekening('1.1.01.01', 'Kas Tunai', '1');
        $this->rekening('2.1.04.01', 'Kegiatan sosial kemasyarakatan dan bantuan RTM');
        $this->rekening('2.1.04.02', 'Utang Laba Bagian Desa');
        $this->rekening('2.1.04.03', 'Pelatihan masyarakat dan kelompok pemanfaat umum');
        $this->rekening('2.1.04.05', 'Utang Laba untuk Peningkatan Kapasitas');
        $this->rekening('2.1.04.06', 'Utang Laba untuk Dana Sosial');
        $this->rekening('2.1.04.07', 'Utang Laba untuk Cadangan Khusus');
        $this->rekening('3.2.01.01', 'Laba Ditahan', '3');
        $this->rekening('4.1.01.01', 'Pendapatan Jasa', '4');
        $this->rekening('5.1.01.01', 'Biaya Operasional', '5');

        // Neraca 2025 seimbang: Kas 3.500 = Pendapatan 4.500 - Biaya 1.000.
        $this->saldo('110101202500', '1.1.01.01', 2025, 0, 3500, 0);
        $this->saldo('410101202500', '4.1.01.01', 2025, 0, 0, 4500);
        $this->saldo('510101202500', '5.1.01.01', 2025, 0, 1000, 0);

        // Saldo kecamatan lama posisi 1-6 (posisi > 3 adalah LABA DITAHAN).
        foreach ([1 => 111, 2 => 222, 3 => 333, 4 => 1000, 5 => 150, 6 => 50] as $urut => $nilai) {
            $this->saldo(str_replace('.', '', self::KEC).'2025'.str_pad((string) $urut, 3, '0', STR_PAD_LEFT), self::KEC, 2025, 0, 0, $nilai);
        }
    }

    private function payload(): array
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

    private function tutupBuku(): void
    {
        $this->post('/transaksi/tutup_buku', [
            'tahun' => 2025,
            'tgl_pakai' => '2018-01-01',
            'pembagian_laba' => 'false',
            'jumlah_riwayat' => 1,
            'total_riwayat' => 1,
        ])->assertRedirect('/transaksi/tutup_buku');
    }

    private function saldoCoa2026(): array
    {
        $kodeCoa = DB::table('rekening_'.self::LOKASI)->pluck('kode_akun')->all();

        return DB::table('saldo_'.self::LOKASI)
            ->where('tahun', 2026)
            ->whereIn('kode_akun', $kodeCoa)
            ->orderBy('kode_akun')
            ->get()
            ->keyBy('kode_akun')
            ->map(fn ($r) => ['debit' => (float) $r->debit, 'kredit' => (float) $r->kredit])
            ->all();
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

    public function test_saldo_dan_jurnal_seimbang_setelah_tutup_buku_dan_alokasi_laba(): void
    {
        $this->tutupBuku();

        $saldoSetelahTutup = $this->saldoCoa2026();
        $debitTutup = array_sum(array_column($saldoSetelahTutup, 'debit'));
        $kreditTutup = array_sum(array_column($saldoSetelahTutup, 'kredit'));
        $this->assertEqualsWithDelta(3500.0, $debitTutup, 0.001, 'Total debit COA setelah tutup buku harus 3.500.');
        $this->assertEqualsWithDelta($debitTutup, $kreditTutup, 0.001, 'Neraca saldo COA setelah tutup buku harus debit = kredit.');
        $this->assertEqualsWithDelta(3500.0, $saldoSetelahTutup['3.2.01.01']['kredit'], 0.001);
        $this->assertEqualsWithDelta(0.0, $saldoSetelahTutup['3.2.01.01']['debit'], 0.001);

        $this->postJson('/transaksi/simpan_laba', $this->payload())
            ->assertOk()
            ->assertJsonPath('success', true);

        $saldo = $this->saldoCoa2026();

        // Nominal input 2.1.04.* tersimpan persis per kode akun (bagian desa = SUM desa).
        $expected = [
            '2.1.04.01' => 150.0,
            '2.1.04.02' => 500.0,
            '2.1.04.03' => 300.0,
            '2.1.04.05' => 250.0,
            '2.1.04.06' => 150.0,
            '2.1.04.07' => 0.0,
        ];
        foreach ($expected as $kode => $nominal) {
            $this->assertEqualsWithDelta(0.0, $saldo[$kode]['debit'], 0.001, $kode.' debit harus 0.');
            $this->assertEqualsWithDelta($nominal, $saldo[$kode]['kredit'], 0.001, $kode.' kredit harus sama dengan input.');
        }

        // Utang Laba Bagian Desa = SUM nominal per desa yang tersimpan.
        $desaRows = DB::table('alokasi_laba_desa')
            ->where('kd_kec', self::KEC)
            ->where('kode_akun', '2.1.04.02')
            ->where('tahun', 2026)
            ->orderBy('kd_desa')
            ->pluck('nominal', 'kd_desa')
            ->map(fn ($v) => (float) $v)
            ->all();
        $this->assertSame(['2001' => 200.0, '2002' => 300.0], $desaRows);
        $this->assertEqualsWithDelta(array_sum($desaRows), $saldo['2.1.04.02']['kredit'], 0.001);

        // Laba Ditahan: kredit = surplus 3.500, debit = alokasi 1.350, net = laba ditahan 2.150.
        $totalAlokasi = array_sum(array_slice($expected, 0, 6));
        $totalLabaDitahan = 2000.0 + 100.0 + 50.0;
        $this->assertEqualsWithDelta(1350.0, $totalAlokasi, 0.001);
        $this->assertEqualsWithDelta(2150.0, $totalLabaDitahan, 0.001);
        $this->assertEqualsWithDelta(3500.0, $saldo['3.2.01.01']['kredit'], 0.001);
        $this->assertEqualsWithDelta($totalAlokasi, $saldo['3.2.01.01']['debit'], 0.001);
        $this->assertEqualsWithDelta($totalLabaDitahan, $saldo['3.2.01.01']['kredit'] - $saldo['3.2.01.01']['debit'], 0.001);

        // Neraca saldo COA seimbang: total debit = total kredit, tidak ada selisih.
        $totalDebit = array_sum(array_column($saldo, 'debit'));
        $totalKredit = array_sum(array_column($saldo, 'kredit'));
        $this->assertEqualsWithDelta(4850.0, $totalDebit, 0.001);
        $this->assertEqualsWithDelta($totalDebit, $totalKredit, 0.001, 'Total debit dan kredit saldo COA harus sama.');
        $this->assertEqualsWithDelta(0.0, $totalDebit - $totalKredit, 0.001);

        // Jurnal alokasi seimbang dan konsisten dengan saldo 2.1.04.* maupun 3.2.01.01.
        $trx = DB::table('transaksi_'.self::LOKASI)->whereNull('deleted_at')->orderBy('rekening_kredit')->get();
        $this->assertCount(5, $trx);
        $jurnalPerAkun = [];
        $jurnalDebit = 0.0;
        $jurnalKredit = 0.0;
        foreach ($trx as $row) {
            $this->assertSame('3.2.01.01', $row->rekening_debit);
            $this->assertEqualsWithDelta((float) $row->jumlah, $saldo[$row->rekening_kredit]['kredit'], 0.001, 'Jurnal vs saldo '.$row->rekening_kredit);
            $jurnalPerAkun[$row->rekening_kredit] = (float) $row->jumlah;
            $jurnalDebit += (float) $row->jumlah;
            $jurnalKredit += (float) $row->jumlah;
        }
        $expectedJurnal = $expected;
        unset($expectedJurnal['2.1.04.07']);
        $this->assertEquals($expectedJurnal, $jurnalPerAkun);
        $this->assertEqualsWithDelta(1350.0, $jurnalDebit, 0.001);
        $this->assertEqualsWithDelta($jurnalDebit, $jurnalKredit, 0.001);
        $this->assertEqualsWithDelta($saldo['3.2.01.01']['debit'], $jurnalDebit, 0.001);
        $this->assertEqualsWithDelta($totalAlokasi, array_sum(array_values($jurnalPerAkun)), 0.001);

        // Simpan ulang mengganti nominal: harus tetap seimbang dan tidak dobel.
        $payloadUlang = $this->payload();
        $payloadUlang['alokasi']['2.1.04.01'] = '100.00';
        $payloadUlang['desa'] = ['2001' => '400.00', '2002' => '200.00'];
        $payloadUlang['laba_ditahan'] = [4 => '2,000.00', 5 => '50.00', 6 => '50.00'];
        $this->postJson('/transaksi/simpan_laba', $payloadUlang)
            ->assertOk()
            ->assertJsonPath('success', true);

        $saldoUlang = $this->saldoCoa2026();
        $this->assertEqualsWithDelta(600.0, $saldoUlang['2.1.04.02']['kredit'], 0.001);
        $this->assertEqualsWithDelta(100.0, $saldoUlang['2.1.04.01']['kredit'], 0.001);
        $this->assertEqualsWithDelta(1400.0, $saldoUlang['3.2.01.01']['debit'], 0.001);
        $this->assertEqualsWithDelta(3500.0, $saldoUlang['3.2.01.01']['kredit'], 0.001);
        $this->assertEqualsWithDelta(2100.0, $saldoUlang['3.2.01.01']['kredit'] - $saldoUlang['3.2.01.01']['debit'], 0.001);
        $debitUlang = array_sum(array_column($saldoUlang, 'debit'));
        $kreditUlang = array_sum(array_column($saldoUlang, 'kredit'));
        $this->assertEqualsWithDelta(4900.0, $debitUlang, 0.001);
        $this->assertEqualsWithDelta($debitUlang, $kreditUlang, 0.001, 'Setelah simpan ulang saldo COA harus tetap seimbang.');
        $this->assertEqualsWithDelta(0.0, $debitUlang - $kreditUlang, 0.001);
        $this->assertSame(5, DB::table('transaksi_'.self::LOKASI)->whereNull('deleted_at')->count());
        $this->assertCount(2, DB::table('alokasi_laba_desa')->where('kd_kec', self::KEC)->where('tahun', 2026)->get());
    }

    public function test_nominal_input_alokasi_laba_sama_persis_dengan_laporan_alokasi_laba(): void
    {
        $this->tutupBuku();

        $payload = $this->payload();
        $this->postJson('/transaksi/simpan_laba', $payload)
            ->assertOk()
            ->assertJsonPath('success', true);

        // Akun 2.1.05.* (Utang Jangka Pendek Lainnya) bukan bagian input alokasi laba dan tidak boleh tampil.
        $this->rekening('2.1.05.01', 'Utang Jangka Pendek Lainnya');
        $this->saldo('210501202600', '2.1.05.01', 2026, 0, 0, 777);

        $teks = $this->teks($this->renderAlokasiLaba());
        $this->assertStringNotContainsString('Utang Jangka Pendek Lainnya', $teks);
        $this->assertStringNotContainsString('Rp. 777.00', $teks);

        // Nilai input per akun (bagian desa = SUM input desa), termasuk akun bernilai 0.
        $inputAkun = [
            '2.1.04.01' => 150.0,
            '2.1.04.02' => 200.0 + 300.0,
            '2.1.04.03' => 300.0,
            '2.1.04.05' => 250.0,
            '2.1.04.06' => 150.0,
            '2.1.04.07' => 0.0,
        ];
        $namaAkun = DB::table('rekening_'.self::LOKASI)
            ->whereIn('kode_akun', array_keys($inputAkun))
            ->orderBy('kode_akun')
            ->pluck('nama_akun', 'kode_akun');

        $jumlahAkunDariLaporan = 0.0;
        foreach ($inputAkun as $kode => $nominal) {
            $nama = $namaAkun[$kode];
            $this->assertSame(
                1,
                preg_match('/'.preg_quote($nama, '/').'\s+Rp\.\s+([\d,.]+)/', $teks, $m),
                'Baris laporan untuk '.$kode.' ('.$nama.') harus tampil.'
            );
            $tampil = (float) str_replace(',', '', $m[1]);
            $this->assertEqualsWithDelta($nominal, $tampil, 0.001, 'Nominal laporan '.$kode.' harus sama dengan input.');
            $jumlahAkunDariLaporan += $tampil;
        }
        $this->assertEqualsWithDelta(1350.0, $jumlahAkunDariLaporan, 0.001);
        $this->assertStringContainsString('Jumlah Rp. 1,350.00', $teks);

        // LABA DITAHAN per posisi input vs tampilan laporan.
        $inputLabaDitahan = [
            'Penambahan Modal DBM' => 2000.0,
            'Penambahan Investasi Usaha' => 100.0,
            'Pendirian Unit Usaha' => 50.0,
        ];
        $jumlahLabaDitahanDariLaporan = 0.0;
        foreach ($inputLabaDitahan as $label => $nominal) {
            $this->assertSame(
                1,
                preg_match('/'.preg_quote($label, '/').'\s+Rp\.\s+([\d,.]+)/', $teks, $m),
                'Baris laporan LABA DITAHAN "'.$label.'" harus tampil.'
            );
            $tampil = (float) str_replace(',', '', $m[1]);
            $this->assertEqualsWithDelta($nominal, $tampil, 0.001, 'Nominal laporan '.$label.' harus sama dengan input.');
            $jumlahLabaDitahanDariLaporan += $tampil;
        }
        $this->assertEqualsWithDelta(2150.0, $jumlahLabaDitahanDariLaporan, 0.001);
        $this->assertStringContainsString('Jumlah Rp. 2,150.00', $teks);

        // Total laporan = jumlah input semua akun + laba ditahan.
        $totalInput = array_sum($inputAkun) + array_sum($inputLabaDitahan);
        $this->assertEqualsWithDelta(3500.0, $totalInput, 0.001);
        $this->assertSame(1, preg_match('/Total Alokasi Laba Usaha\s+Rp\.\s+([\d,.]+)/', $teks, $mt));
        $this->assertEqualsWithDelta($totalInput, (float) str_replace(',', '', $mt[1]), 0.001);
        $this->assertStringContainsString('Laba/Rugi Tahun 2025 Rp. 3,500.00', $teks);

        // Per-desa: yang di-input per desa tersimpan persis dan SUM-nya = baris Utang Laba Bagian Desa.
        $desa = DB::table('alokasi_laba_desa')
            ->where('kd_kec', self::KEC)
            ->where('kode_akun', '2.1.04.02')
            ->where('tahun', 2026)
            ->orderBy('kd_desa')
            ->pluck('nominal', 'kd_desa')
            ->map(fn ($v) => (float) $v)
            ->all();
        $this->assertSame(['2001' => 200.0, '2002' => 300.0], $desa);
        $this->assertSame(1, preg_match('/Utang Laba Bagian Desa\s+Rp\.\s+([\d,.]+)/', $teks, $md));
        $this->assertEqualsWithDelta(array_sum($desa), (float) str_replace(',', '', $md[1]), 0.001);
        // Breakdown per-desa tampil di laporan dengan nama desa dan nominal yang sama dengan input.
        $namaDesa = DB::table('desa')->whereIn('kd_desa', array_keys($desa))->pluck('nama_desa', 'kd_desa')->all();
        $jumlahDesaDariLaporan = 0.0;
        foreach ($desa as $kdDesa => $nominal) {
            $nama = $namaDesa[$kdDesa];
            $this->assertSame(
                1,
                preg_match('/'.preg_quote($nama, '/').'\s+Rp\.\s+([\d,.]+)/', $teks, $mv),
                'Baris breakdown desa '.$nama.' harus tampil.'
            );
            $tampil = (float) str_replace(',', '', $mv[1]);
            $this->assertEqualsWithDelta($nominal, $tampil, 0.001, 'Nominal desa '.$nama.' harus sama dengan input.');
            $jumlahDesaDariLaporan += $tampil;
        }
        $this->assertEqualsWithDelta(array_sum($desa), $jumlahDesaDariLaporan, 0.001, 'Jumlah breakdown desa harus sama dengan nominal akun.');

        // Nominal tersimpan di saldo = nominal tampil di laporan untuk semua akun 2.1.04.*.
        $saldoAkun = DB::table('saldo_'.self::LOKASI)
            ->where('tahun', 2026)
            ->whereIn('kode_akun', array_keys($inputAkun))
            ->pluck('kredit', 'kode_akun')
            ->map(fn ($v) => (float) $v)
            ->all();
        $this->assertEquals($inputAkun, $saldoAkun);
    }
}
