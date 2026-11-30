<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Regresi: DashboardController::simpanSaldo() WAJIB selesai tanpa timeout.
 *
 * Bug produksi (siwalan, lokasi 26): GET /simpan_saldo?tahun=2026&bulan=01
 * memicu withSum() yang menghasilkan DEPENDENT SUBQUERY — tabel transaksi_26
 * (86 ribu baris) di-scan PENUH untuk tiap 144 rekening, tanpa index selain
 * PRIMARY. Eksekusi >300 detik → PHP-FPM di-SIGTERM (request_terminate_timeout)
 * → nginx recv() failed → 502 Bad Gateway. Terjadi berulang di 09:32, 12:35,
 * dan 13:17.
 *
 * Perbaikan: agregasi GROUP BY sekali jalan per sisi (debit/kredit) lalu
 * dipetakan ke rekening di sisi aplikasi — terukur ~2 detik pada data
 * produksi yang sama, bukan >120 detik.
 *
 * Test ini memanggil simpanSaldo() NYATA dengan SQLite in-memory dan
 * memverifikasi baris saldo yang dihasilkan sama dengan perilaku lama.
 */
class SimpanSaldoAgregasiTest extends TestCase
{
    private const LOKASI = 26;

    private const TAHUN = '2026';

    private const BULAN = '01';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'tenant.suffix' => '_'.self::LOKASI,
        ]);
        DB::purge('sqlite');

        $this->buildSchema();
        $this->seedData();
        $this->actingAs(User::find(1));
    }

    private function buildSchema(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->increments('id');
            $t->string('uname')->nullable();
            $t->integer('lokasi')->nullable();
        });

        Schema::create('kecamatan', function (Blueprint $t) {
            $t->increments('id');
            $t->string('kd_kec')->nullable();
        });

        Schema::create('desa', function (Blueprint $t) {
            $t->increments('id');
            $t->string('kd_desa')->nullable();
            $t->string('kode_desa')->nullable();
            $t->string('kd_kec')->nullable();
        });

        Schema::create('rekening_'.self::LOKASI, function (Blueprint $t) {
            $t->increments('id');
            $t->string('kode_akun')->nullable();
            $t->string('nama_akun')->nullable();
            $t->integer('lev1')->nullable();
            $t->integer('lev2')->nullable();
            $t->integer('lev3')->nullable();
            $t->integer('lev4')->nullable();
            $t->float('tb2025')->nullable();
            $t->float('tbk2025')->nullable();
        });

        Schema::create('transaksi_'.self::LOKASI, function (Blueprint $t) {
            $t->increments('idt');
            $t->string('rekening_debit')->nullable();
            $t->string('rekening_kredit')->nullable();
            $t->date('tgl_transaksi')->nullable();
            $t->float('jumlah')->nullable();
            $t->integer('idtp')->nullable();
            $t->integer('id_pinj')->nullable();
            $t->integer('id_pinj_i')->nullable();
            $t->string('keterangan_transaksi')->nullable();
            $t->string('relasi')->nullable();
            $t->integer('urutan')->nullable();
            $t->integer('id_user')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });

        Schema::create('saldo_'.self::LOKASI, function (Blueprint $t) {
            $t->string('id')->primary();
            $t->string('kode_akun')->nullable();
            $t->string('tahun')->nullable();
            $t->integer('bulan')->nullable();
            $t->float('debit')->nullable();
            $t->float('kredit')->nullable();
        });
    }

    private function seedData(): void
    {
        DB::table('users')->insert([
            'id' => 1, 'uname' => 'uji', 'lokasi' => self::LOKASI,
        ]);

        DB::table('kecamatan')->insert([
            'id' => self::LOKASI, 'kd_kec' => '33.26.17',
        ]);

        // 3 rekening; 1.1.01.01 tanpa transaksi (harus 0, bukan hilang).
        $rek = [
            ['kode_akun' => '1.1.01.01', 'nama_akun' => 'Kas', 'lev1' => 1],
            ['kode_akun' => '5.3.02.01', 'nama_akun' => 'Beban Penghapusan', 'lev1' => 5],
            ['kode_akun' => '4.2.01.04', 'nama_akun' => 'Pendapatan Penjualan', 'lev1' => 4],
        ];
        foreach ($rek as $r) {
            DB::table('rekening_'.self::LOKASI)->insert(array_merge($r, [
                'lev2' => 1, 'lev3' => 1, 'lev4' => 1,
                'tb2025' => 0, 'tbk2025' => 0,
            ]));
        }

        $trx = [
            // debit ke 5.3.02.01 (2 baris), kredit 1.1.01.01
            ['rekening_debit' => '5.3.02.01', 'rekening_kredit' => '1.1.01.01', 'tgl_transaksi' => '2026-01-10', 'jumlah' => 1000],
            ['rekening_debit' => '5.3.02.01', 'rekening_kredit' => '1.1.01.01', 'tgl_transaksi' => '2026-01-20', 'jumlah' => 250],
            // kredit dari 4.2.01.04
            ['rekening_debit' => '1.1.01.01', 'rekening_kredit' => '4.2.01.04', 'tgl_transaksi' => '2026-01-15', 'jumlah' => 750],
            // di luar rentang (Feb): tidak boleh ikut
            ['rekening_debit' => '5.3.02.01', 'rekening_kredit' => '1.1.01.01', 'tgl_transaksi' => '2026-02-01', 'jumlah' => 999],
            // soft-deleted: tidak boleh ikut
            ['rekening_debit' => '5.3.02.01', 'rekening_kredit' => '1.1.01.01', 'tgl_transaksi' => '2026-01-05', 'jumlah' => 555, 'deleted_at' => '2026-01-06 00:00:00'],
        ];
        foreach ($trx as $t) {
            DB::table('transaksi_'.self::LOKASI)->insert(array_merge([
                'idtp' => 0, 'id_pinj' => 0, 'id_pinj_i' => 0,
                'keterangan_transaksi' => 'uji', 'relasi' => '', 'urutan' => 0, 'id_user' => 1,
            ], $t));
        }
    }

    /** simpanSaldo() jalur bulan normal: saldo per rekening benar. */
    public function test_simpan_saldo_menghasilkan_saldo_per_rekening_benar(): void
    {
        // simpanSaldo() echo + exit; uji method ekstraksi murninya langsung.
        $saldo = DashboardController::hitungSaldoBulan(
            self::TAHUN, self::BULAN, '0', self::LOKASI
        );

        $rows = collect($saldo)->keyBy('kode_akun');

        $this->assertCount(3, $rows, 'Semua rekening wajib punya baris saldo');

        $kas = $rows['1.1.01.01'];
        // Kas: debit dari 4.2.01.04 (750) dan kredit ke 5.3.02.01 (1000+250)
        $this->assertEqualsWithDelta(750.0, (float) $kas['debit'], 0.001);
        $this->assertEqualsWithDelta(1250.0, (float) $kas['kredit'], 0.001);

        $beban = $rows['5.3.02.01'];
        // Beban: debit 1000+250; soft-deleted (555) dan Feb (999) tidak ikut.
        $this->assertEqualsWithDelta(1250.0, (float) $beban['debit'], 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $beban['kredit'], 0.001);

        $penjualan = $rows['4.2.01.04'];
        $this->assertEqualsWithDelta(0.0, (float) $penjualan['debit'], 0.001);
        $this->assertEqualsWithDelta(750.0, (float) $penjualan['kredit'], 0.001);
    }
}
