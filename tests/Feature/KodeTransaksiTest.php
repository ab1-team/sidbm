<?php

namespace Tests\Feature;

use App\Models\Transaksi;
use App\Services\KodeTransaksi;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Tes generator kode transaksi per-kecamatan:
 * format `yy` + 4 digit urutan, reset tahunan, satu kode per aksi bisnis,
 * data lama NULL tidak di-backfill, dan DDL SQL idempoten.
 */
class KodeTransaksiTest extends TestCase
{
    private const LOKASI = 778;

    protected function setUp(): void
    {
        set_error_handler(function ($errno) {
            return $errno === E_DEPRECATED || $errno === E_USER_DEPRECATED;
        });

        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'tenant.suffix' => '_'.self::LOKASI,
        ]);
        DB::purge('sqlite');

        Schema::create('transaksi_'.self::LOKASI, function (Blueprint $t) {
            $t->increments('idt');
            $t->string('kode', 6)->nullable();
            $t->date('tgl_transaksi')->nullable();
            $t->string('rekening_debit')->nullable();
            $t->string('rekening_kredit')->nullable();
            $t->integer('idtp')->nullable();
            $t->string('id_pinj')->nullable();
            $t->string('id_pinj_i')->nullable();
            $t->text('keterangan_transaksi')->nullable();
            $t->string('relasi')->nullable();
            $t->float('jumlah')->nullable();
            $t->string('urutan')->nullable();
            $t->integer('id_user')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->dateTime('updated_at')->nullable();
            $t->dateTime('deleted_at')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
        restore_error_handler();
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'tgl_transaksi' => '2026-06-01',
            'rekening_debit' => '1.1.01.01',
            'rekening_kredit' => '4.1.01.01',
            'idtp' => 0,
            'id_pinj' => '0',
            'id_pinj_i' => '0',
            'keterangan_transaksi' => 'uji kode',
            'relasi' => '-',
            'jumlah' => 1000,
            'urutan' => '0',
            'id_user' => 1,
            'deleted_at' => null,
        ], $override);
    }

    private function semuaKode(): array
    {
        return DB::table('transaksi_'.self::LOKASI)
            ->orderBy('idt')
            ->pluck('kode')
            ->all();
    }

    public function test_format_kode_dan_urutan_dalam_tahun_sama(): void
    {
        Carbon::setTestNow('2026-06-01 10:00:00');

        $pertama = KodeTransaksi::buat($this->payload());
        $kedua = KodeTransaksi::buat($this->payload());

        $this->assertSame('260001', $pertama->kode);
        $this->assertSame('260002', $kedua->kode);
        $this->assertMatchesRegularExpression('/^\d{2}\d{4}$/', $pertama->kode);
        $this->assertSame(['260001', '260002'], $this->semuaKode());
    }

    public function test_urutan_reset_tiap_tahun_baru(): void
    {
        Carbon::setTestNow('2026-12-31 23:59:00');
        $akhir2026 = KodeTransaksi::buat($this->payload());
        $this->assertSame('260001', $akhir2026->kode);

        Carbon::setTestNow('2027-01-01 00:00:01');
        $awal2027 = KodeTransaksi::buat($this->payload());
        $kedua2027 = KodeTransaksi::buat($this->payload());
        $this->assertSame('270001', $awal2027->kode);
        $this->assertSame('270002', $kedua2027->kode);

        // Kembali ke tahun 2026: urutan 2026 berlanjut, tidak bentrok dengan 2027.
        Carbon::setTestNow('2026-12-31 23:59:59');
        $lanjut2026 = KodeTransaksi::buat($this->payload());
        $this->assertSame('260002', $lanjut2026->kode);
    }

    public function test_multi_baris_satu_aksi_memakai_kode_sama_dan_aksi_berbeda_berbeda_kode(): void
    {
        Carbon::setTestNow('2026-03-15 08:00:00');

        // Satu aksi dengan dua kali Transaksi::create (mis. angsuran web/API).
        $kodeAksi = KodeTransaksi::untukAksi(function (string $kode) {
            $baris = $this->payload(['kode' => $kode]);
            Transaksi::create($baris);
            $baris['keterangan_transaksi'] = 'uji kode baris kedua';
            Transaksi::create($baris);

            return $kode;
        });

        // Aksi lain dengan multi-row insert (mis. jurnal satu batch).
        $this->assertTrue(KodeTransaksi::insert([
            $this->payload(),
            $this->payload(),
            $this->payload(),
        ]));

        // Aksi ketiga: satu baris.
        $ketiga = KodeTransaksi::buat($this->payload());

        $this->assertSame('260001', $kodeAksi);
        $this->assertSame('260002', DB::table('transaksi_'.self::LOKASI)->where('idt', 3)->value('kode'));
        $this->assertSame('260003', $ketiga->kode);
        $this->assertSame([
            '260001', '260001',
            '260002', '260002', '260002',
            '260003',
        ], $this->semuaKode());
    }

    public function test_data_lama_null_tidak_diisi_dan_kode_terhapus_tetap_dihitung(): void
    {
        Carbon::setTestNow('2026-05-05 09:00:00');

        // Data lama: kode NULL (tidak di-backfill).
        DB::table('transaksi_'.self::LOKASI)->insert($this->payload(['kode' => null]));
        // Baris soft-deleted dengan kode tertinggi tetap dihitung agar kode tidak dipakai ulang.
        DB::table('transaksi_'.self::LOKASI)->insert($this->payload([
            'kode' => '260009',
            'deleted_at' => '2026-05-01 00:00:00',
        ]));

        $baru = KodeTransaksi::buat($this->payload());

        $this->assertSame('260010', $baru->kode);
        $this->assertNull(DB::table('transaksi_'.self::LOKASI)->where('idt', 1)->value('kode'));
    }

    public function test_mulai_dan_selesai_dapat_dipakai_untuk_transaksi_manual(): void
    {
        Carbon::setTestNow('2026-07-07 07:07:00');

        $kode = KodeTransaksi::mulai();
        $baris = $this->payload(['kode' => $kode]);
        Transaksi::create($baris);
        $baris['keterangan_transaksi'] = 'baris kedua';
        Transaksi::create($baris);
        KodeTransaksi::selesai();

        $this->assertSame('260001', $kode);
        $this->assertSame(['260001', '260001'], $this->semuaKode());

        $this->assertSame('260002', KodeTransaksi::buat($this->payload())->kode);
    }

    public function test_urutan_melebihi_9999_ditolak(): void
    {
        Carbon::setTestNow('2026-01-01 00:00:00');
        DB::table('transaksi_'.self::LOKASI)->insert($this->payload(['kode' => '269999']));

        $this->expectException(RuntimeException::class);
        KodeTransaksi::buat($this->payload());
    }

    public function test_file_ddl_kode_transaksi_idempoten_untuk_kedua_schema(): void
    {
        $path = base_path('database/sql/2026_12_21_add_kode_transaksi.sql');
        $this->assertFileExists($path);
        $sql = file_get_contents($path);

        $this->assertStringContainsString('ADD COLUMN `kode` VARCHAR(6) NULL DEFAULT NULL', $sql);
        $this->assertStringContainsString('ADD INDEX `idx_transaksi_kode` (`kode`)', $sql);
        $this->assertStringContainsString('information_schema.COLUMNS', $sql);
        $this->assertStringContainsString('information_schema.STATISTICS', $sql);
        $this->assertStringContainsString("TABLE_NAME REGEXP '^transaksi_[0-9]+$'", $sql);
        $this->assertStringContainsString('TABLE_SCHEMA = DATABASE()', $sql);
        $this->assertStringContainsString('DROP PROCEDURE IF EXISTS `sidbm_add_kode_transaksi`', $sql);
        $this->assertStringContainsString('CALL `sidbm_add_kode_transaksi`()', $sql);
        $this->assertStringContainsString('schema `sidbm`', $sql);
        $this->assertStringContainsString('schema `siupk_sidbm`', $sql);
        // Aditif: tidak ada backfill/update data lama.
        $this->assertStringNotContainsString('UPDATE `transaksi_', $sql);
    }

    public function test_generator_memakai_advisory_lock_mysql(): void
    {
        $source = file_get_contents(base_path('app/Services/KodeTransaksi.php'));

        $this->assertStringContainsString('GET_LOCK', $source);
        $this->assertStringContainsString('RELEASE_LOCK', $source);
        $this->assertStringContainsString("'mysql'", $source);
        $this->assertStringContainsString("'mariadb'", $source);
    }
}
