<?php

namespace Tests\Feature;

use App\Http\Controllers\PelaporanController;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

class LppRealisasiKonsistensiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'tenant.suffix' => '_107']);
        DB::purge('sqlite');

        Schema::create('jenis_produk_pinjaman', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('lokasi');
        });
        Schema::create('sebutan_desa', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('sebutan_desa');
        });
        Schema::create('desa', function (Blueprint $table) {
            $table->string('kd_desa')->primary();
            $table->string('kode_desa');
            $table->string('nama_desa');
            $table->integer('sebutan');
        });
        Schema::create('kelompok_107', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('desa');
            $table->string('nama_kelompok');
            $table->string('ketua');
        });
        Schema::create('pinjaman_kelompok_107', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('id_kel');
            $table->integer('jenis_pp');
            $table->string('sistem_angsuran');
            $table->string('status');
            $table->date('tgl_cair');
            $table->date('tgl_lunas')->nullable();
        });
        Schema::create('real_angsuran_107', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('loan_id');
            $table->dateTime('tgl_transaksi');
            $table->double('realisasi_pokok');
            $table->double('realisasi_jasa');
            $table->double('sum_pokok');
            $table->double('sum_jasa');
        });
        Schema::create('rencana_angsuran_107', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('loan_id');
            $table->date('jatuh_tempo');
        });

        DB::table('jenis_produk_pinjaman')->insert(['id' => 1, 'lokasi' => '0']);
        DB::table('sebutan_desa')->insert(['id' => 1, 'sebutan_desa' => 'Desa']);
        DB::table('desa')->insert(['kd_desa' => '107001', 'kode_desa' => '001', 'nama_desa' => 'Sanankulon', 'sebutan' => 1]);
        DB::table('kelompok_107')->insert(['id' => 1, 'desa' => '107001', 'nama_kelompok' => 'Kelompok Uji', 'ketua' => 'Ketua']);
        DB::table('pinjaman_kelompok_107')->insert(['id' => 1, 'id_kel' => 1, 'jenis_pp' => 1, 'sistem_angsuran' => '1', 'status' => 'A', 'tgl_cair' => '2026-01-01']);
    }

    public static function monthlyCases(): array
    {
        return [
            'desa stale snapshot' => ['desa', true, '30'],
            'kelompok stale snapshot' => ['kelompok', true, '30'],
            'desa hidden hari' => ['desa', false, '22'],
            'kelompok hidden hari' => ['kelompok', false, '22'],
        ];
    }

    /** @dataProvider monthlyCases */
    public function test_monthly_realisasi_uses_ledger_and_complete_month(string $report, bool $stale, string $day): void
    {
        $this->seedLedger($stale);
        $november = $this->reportLoan($report, '2026', '11', $day);
        $december = $this->reportLoan($report, '2026', '12', $day);

        foreach (['pokok' => 1000000, 'jasa' => 100000] as $component => $amount) {
            $this->assertEquals(2 * $amount, $november->{'real_sum_realisasi_'.$component});
            $this->assertEquals(2 * $amount, $november->{'lpp_real_sd_ini_'.$component} ?? $november->saldo->{'sum_'.$component});
            $this->assertEquals(2 * $amount, $december->{'lpp_real_bulan_lalu_'.$component} ?? ($december->saldo->{'sum_'.$component} - $december->{'real_sum_realisasi_'.$component}));
            $this->assertEquals($amount, $december->{'real_sum_realisasi_'.$component});
            $this->assertEquals(3 * $amount, $december->{'lpp_real_sd_ini_'.$component} ?? $december->saldo->{'sum_'.$component});
        }

        $january = $this->reportLoan($report, '2027', '01', '22');
        $this->assertEquals(3000000, $january->lpp_real_bulan_lalu_pokok);
        $this->assertEquals($december->lpp_real_sd_ini_pokok, $january->lpp_real_bulan_lalu_pokok);
        $this->assertEquals($december->lpp_real_sd_ini_jasa, $january->lpp_real_bulan_lalu_jasa);
        $this->assertEquals(0, $january->real_sum_realisasi_pokok ?? 0);
    }

    public function test_monthly_bounds_include_last_day_and_exclude_next_month(): void
    {
        $this->seedLedger(false);
        DB::table('real_angsuran_107')->where('id', 103)->update(['tgl_transaksi' => '2026-11-30 23:59:59']);
        DB::table('real_angsuran_107')->where('id', 102)->update(['tgl_transaksi' => '2026-12-01 00:00:00']);

        foreach (['desa', 'kelompok'] as $report) {
            $loan = $this->reportLoan($report, '2026', '11', '22');
            $this->assertEquals(2000000, $loan->real_sum_realisasi_pokok);
            $this->assertEquals(200000, $loan->real_sum_realisasi_jasa);
            $this->assertEquals(2000000, $loan->lpp_real_sd_ini_pokok);
            $this->assertEquals(0, $loan->lpp_real_bulan_lalu_pokok);
        }
    }

    public function test_loan_without_payments_has_zero_realisasi(): void
    {
        foreach (['desa', 'kelompok'] as $report) {
            $loan = $this->reportLoan($report, '2026', '12', '22');
            $this->assertEquals(0, $loan->lpp_real_bulan_lalu_pokok);
            $this->assertEquals(0, $loan->lpp_real_bulan_lalu_jasa);
            $this->assertEquals(0, $loan->lpp_real_sd_ini_pokok);
            $this->assertEquals(0, $loan->lpp_real_sd_ini_jasa);
        }
    }

    public function test_weekly_reports_include_saturday_and_exclude_next_sunday(): void
    {
        $this->seedLedger(false);
        DB::table('pinjaman_kelompok_107')->update(['sistem_angsuran' => '12']);
        DB::table('real_angsuran_107')->where('id', 103)->update(['tgl_transaksi' => '2026-11-28']);
        DB::table('real_angsuran_107')->where('id', 102)->update(['tgl_transaksi' => '2026-11-29']);

        foreach (['desa', 'kelompok'] as $report) {
            $loan = $this->reportLoan($report, '2026', '11', '25', true);
            $this->assertEquals(1000000, $loan->real_sum_realisasi_pokok);
            $this->assertEquals(1000000, $loan->lpp_real_bulan_lalu_pokok);
            $this->assertEquals(2000000, $loan->lpp_real_sd_ini_pokok);
            $this->assertEquals('2026-11-28', $loan->saldo->tgl_transaksi);
        }
    }

    private function seedLedger(bool $stale): void
    {
        foreach ([[101, '2026-11-10', 1], [102, '2026-12-05', $stale ? 2 : 3], [103, '2026-11-25', 2]] as [$id, $date, $snapshot]) {
            DB::table('real_angsuran_107')->insert([
                'id' => $id, 'loan_id' => 1, 'tgl_transaksi' => $date,
                'realisasi_pokok' => 1000000, 'realisasi_jasa' => 100000,
                'sum_pokok' => $snapshot * 1000000, 'sum_jasa' => $snapshot * 100000,
            ]);
        }
    }

    private function reportLoan(string $report, string $year, string $month, string $day, bool $weekly = false)
    {
        $captured = null;
        $view = Mockery::mock(ViewContract::class);
        $view->shouldReceive('render')->once()->andReturn('LPP');
        View::shouldReceive('make')->once()->withArgs(function ($name, $data) use ($report, &$captured) {
            $this->assertSame('pelaporan.view.perkembangan_piutang.lpp_'.$report, $name);
            $captured = $data;

            return true;
        })->andReturn($view);

        $method = new ReflectionMethod(PelaporanController::class, 'pinjaman_per_'.$report.($weekly ? '_mingguan' : ''));
        $method->setAccessible(true);
        $method->invoke(new PelaporanController, [
            'tahun' => $year, 'bulan' => $month, 'hari' => $day, 'bulanan' => true,
            'tgl_kondisi' => "$year-$month-$day", 'kec' => (object) ['id' => 107], 'type' => 'html',
        ]);

        return $captured['jenis_pp']->first()->pinjaman_kelompok->sole();
    }
}
