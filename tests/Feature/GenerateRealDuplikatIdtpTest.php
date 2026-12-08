<?php

namespace Tests\Feature;

use App\Models\RealAngsuran;
use App\Models\User;
use App\Services\GenerateService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Session;
use Tests\TestCase;

/**
 * Regresi: generate/save tidak lagi 1062 Duplicate entry saat idtp dipakai
 * lintas loan (kasus rowokele, real_angsuran_107 id 25446).
 *
 * Skema nyata: real_angsuran.id = idtp transaksi. Baris yatim (loan sudah
 * terhapus dari pinjaman_kelompok) memegang id yang sama dengan idtp milik
 * loan hidup lain; generate loan hidup gagal insert karena PRIMARY bentrok,
 * batch 30 loan ikut 500.
 *
 * Perbaikan: baris real yang id-nya dipakai loan BERBEDA (dan tidak ikut
 * dihapus generate ini) di-skip, bukan menimpa.
 */
class GenerateRealDuplikatIdtpTest extends TestCase
{
    private const LOKASI = 107;

    private const IDTP = 25446;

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
        DB::table('users')->insert(['id' => 1, 'uname' => 'uji']);
        Session::put('lokasi', self::LOKASI);
        $this->actingAs(User::find(1));
    }

    private function buildSchema(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->increments('id');
            $t->string('uname')->nullable();
        });

        Schema::create('real_angsuran_'.self::LOKASI, function (Blueprint $t) {
            $t->increments('id');
            $t->string('loan_id')->nullable();
            $t->date('tgl_transaksi')->nullable();
            $t->float('realisasi_pokok')->default(0);
            $t->float('realisasi_jasa')->default(0);
            $t->float('sum_pokok')->default(0);
            $t->float('sum_jasa')->default(0);
            $t->float('saldo_pokok')->default(0);
            $t->float('saldo_jasa')->default(0);
            $t->float('tunggakan_pokok')->default(0);
            $t->float('tunggakan_jasa')->default(0);
            $t->dateTime('lu')->nullable();
            $t->integer('id_user')->nullable();
        });
    }

    /** Baris milik loan lain pada id sama harus di-skip, bukan 1062. */
    public function test_real_yang_idnya_dipakai_loan_lain_di_skip(): void
    {
        // Baris yatim: loan 21536 (sudah tidak ada) memegang id 25446.
        DB::table('real_angsuran_'.self::LOKASI)->insert([
            'id' => self::IDTP, 'loan_id' => '21536', 'tgl_transaksi' => '2026-12-07',
            'realisasi_pokok' => 300000, 'lu' => '2026-12-07 10:00:00', 'id_user' => 1,
        ]);

        // Generate loan 21302 ingin insert real dgn id 25446 juga.
        $service = new GenerateService;
        $method = new \ReflectionMethod($service, 'siapkanReal');
        $method->setAccessible(true);

        $real = $method->invoke($service, [[
            'id' => self::IDTP, 'loan_id' => '21302', 'tgl_transaksi' => '2026-11-23',
            'realisasi_pokok' => 300000, 'lu' => '2026-12-08 10:00:00', 'id_user' => 1,
        ]]);

        $this->assertSame([], $real, 'Baris real milik loan lain wajib di-skip');

        // Baris yatim TIDAK ikut terhapus: data milik loan lain aman.
        $this->assertDatabaseHas('real_angsuran_'.self::LOKASI, [
            'id' => self::IDTP, 'loan_id' => '21536',
        ]);
    }

    /** Baris milik loan yang sama boleh lewat (regenerasi normal). */
    public function test_real_milik_loan_sama_tetap_diinsert(): void
    {
        DB::table('real_angsuran_'.self::LOKASI)->insert([
            'id' => self::IDTP, 'loan_id' => '21302', 'tgl_transaksi' => '2026-11-23',
            'realisasi_pokok' => 100000, 'lu' => '2026-12-07 10:00:00', 'id_user' => 1,
        ]);

        $service = new GenerateService;
        $method = new \ReflectionMethod($service, 'siapkanReal');
        $method->setAccessible(true);

        $real = $method->invoke($service, [[
            'id' => self::IDTP, 'loan_id' => '21302', 'tgl_transaksi' => '2026-11-23',
            'realisasi_pokok' => 300000, 'lu' => '2026-12-08 10:00:00', 'id_user' => 1,
        ]]);

        $this->assertCount(1, $real, 'Regenerasi milik loan sendiri tidak boleh terblokir');
        $this->assertEqualsWithDelta(300000.0, (float) $real[0]['realisasi_pokok'], 0.001);
    }

    /** Model RealAngsuran resolve tabel tenant dengan benar. */
    public function test_real_angsuran_pakai_tabel_tenant(): void
    {
        $this->assertSame('real_angsuran_'.self::LOKASI, (new RealAngsuran)->getTable());
    }
}
