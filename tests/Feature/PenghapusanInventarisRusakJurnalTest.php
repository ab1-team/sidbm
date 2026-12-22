<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Session;
use Tests\TestCase;

/**
 * Regresi: penghapusan inventaris dengan alasan `rusak` WAJIB membuat jurnal.
 *
 * Bug produksi (lokasi 446, inventaris id 15 "3 Kursi", 2026-11-17):
 * status inventaris berubah menjadi `Rusak` tapi `transaksi_446` kosong pada
 * tanggal itu. Penyebab: commit bdcdcec4c (2024-07-05) membungkus
 * Transaksi::create dengan `if ($status != 'rusak')`, lalu me-return
 * success:true dengan view kosong — UI melaporkan "berhasil" tanpa jurnal.
 *
 * Test ini memanggil TransaksiController::store() NYATA (bukan grep sumber),
 * dengan SQLite in-memory, supaya lolos/gagalnya ditentukan oleh perilaku.
 */
class PenghapusanInventarisRusakJurnalTest extends TestCase
{
    private const LOKASI = 446;

    private const TGL = '17/11/2026';

    private const TGL_DB = '2026-11-17';

    private const ID_INV = 15;

    private const HARGA_SATUAN = 650000;

    private const UNIT_AWAL = 3;

    protected function setUp(): void
    {
        set_error_handler(function (int $errno, string $errstr, string $errfile = '') {
            if ($errno === E_DEPRECATED && str_contains($errfile, DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR)) {
                return true;
            }

            return false;
        });

        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'tenant.suffix' => '_'.self::LOKASI,
        ]);
        DB::purge('sqlite');

        $this->buildSchema();
        $this->seedData();

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('kecamatan_id')->nullable();
            $table->integer('aktor_id')->nullable();
            foreach ([
                'wilayah_nama', 'aktor_nama', 'aktor_username', 'aktor_guard',
                'aksi', 'metode', 'tabel', 'entitas', 'record_id', 'data_lama',
                'data_baru', 'kondisi', 'ip_address', 'user_agent', 'method',
                'route', 'url', 'koneksi',
            ] as $column) {
                $table->text($column)->nullable();
            }
            $table->dateTime('created_at');
        });

        $this->withoutMiddleware();
        Session::put('lokasi', self::LOKASI);
        $this->actingAs(User::find(1));
    }

    protected function tearDown(): void
    {
        restore_error_handler();

        parent::tearDown();
    }

    private function buildSchema(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->increments('id');
            $t->string('name')->nullable();
            $t->string('email')->unique();
            $t->string('password')->nullable();
            $t->integer('lokasi')->nullable();
        });

        Schema::create('kecamatan', function (Blueprint $t) {
            $t->increments('id');
            $t->char('kd_kec', 10)->nullable();
            $t->string('pembulatan')->nullable();
            $t->date('tgl_pakai')->nullable();
        });

        Schema::create('rekening_'.self::LOKASI, function (Blueprint $t) {
            $t->increments('id');
            $t->string('kode_akun')->nullable();
            $t->string('nama_akun')->nullable();
            $t->integer('lev1')->nullable();
            $t->integer('lev2')->nullable();
            $t->integer('lev3')->nullable();
            $t->integer('lev4')->nullable();
        });

        Schema::create('transaksi_'.self::LOKASI, function (Blueprint $t) {
            $t->increments('idt');
            $t->string('kode', 6)->nullable();
            $t->date('tgl_transaksi')->nullable();
            $t->string('rekening_debit')->nullable();
            $t->string('rekening_kredit')->nullable();
            $t->integer('idtp')->default(0);
            $t->integer('id_pinj')->default(0);
            $t->integer('id_pinj_i')->default(0);
            $t->string('keterangan_transaksi')->nullable();
            $t->string('relasi')->nullable();
            $t->float('jumlah')->nullable();
            $t->integer('urutan')->default(0);
            $t->integer('id_user')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->dateTime('updated_at')->nullable();
            $t->dateTime('deleted_at')->nullable();
        });

        Schema::create('inventaris_'.self::LOKASI, function (Blueprint $t) {
            $t->increments('id');
            $t->integer('lokasi')->nullable();
            $t->string('nama_barang')->nullable();
            $t->date('tgl_beli')->nullable();
            $t->integer('unit')->nullable();
            $t->float('harsat')->nullable();
            $t->integer('umur_ekonomis')->nullable();
            $t->integer('jenis')->nullable();
            $t->integer('kategori')->nullable();
            $t->string('status')->nullable();
            $t->date('tgl_validasi')->nullable();
        });
    }

    private function seedData(): void
    {
        DB::table('users')->insert([
            'id' => 1, 'name' => 'Uji Rusak', 'email' => 'rusak@sidbm.test',
            'password' => 'x', 'lokasi' => self::LOKASI,
        ]);

        DB::table('kecamatan')->insert([
            'id' => self::LOKASI, 'kd_kec' => '010', 'pembulatan' => '500',
            'tgl_pakai' => '2023-01-01',
        ]);

        DB::table('rekening_'.self::LOKASI)->insert([
            [
                'kode_akun' => '1.2.02.03',
                'nama_akun' => 'Akumulasi penyusutan Inventaris/Peralatan',
                'lev1' => 1, 'lev2' => 2, 'lev3' => 2, 'lev4' => 3,
            ],
            [
                'kode_akun' => '5.3.02.01',
                'nama_akun' => 'Beban Penghapusan Aset Tetap',
                'lev1' => 5, 'lev2' => 3, 'lev3' => 2, 'lev4' => 1,
            ],
            [
                'kode_akun' => '1.1.01.01',
                'nama_akun' => 'Kas',
                'lev1' => 1, 'lev2' => 1, 'lev3' => 1, 'lev4' => 1,
            ],
            [
                'kode_akun' => '4.2.01.04',
                'nama_akun' => 'Pendapatan Penjualan Aset Tetap',
                'lev1' => 4, 'lev2' => 2, 'lev3' => 1, 'lev4' => 4,
            ],
            [
                'kode_akun' => '4.3.01.01',
                'nama_akun' => 'Pendapatan revaluasi Aset',
                'lev1' => 4, 'lev2' => 3, 'lev3' => 1, 'lev4' => 1,
            ],
        ]);

        // Persis data produksi lokasi 446: 3 Kursi, harsat 650.000, umur 60,
        // tgl_beli 2015-08-16 sudah melewati umur ekonomis sehingga NB = 1.
        DB::table('inventaris_'.self::LOKASI)->insert([
            'id' => self::ID_INV,
            'lokasi' => self::LOKASI,
            'nama_barang' => '3 Kursi ',
            'tgl_beli' => '2015-08-16',
            'unit' => self::UNIT_AWAL,
            'harsat' => self::HARGA_SATUAN,
            'umur_ekonomis' => 60,
            'jenis' => 1,
            'kategori' => 4,
            'status' => 'Baik',
            'tgl_validasi' => null,
        ]);
    }

    /**
     * Payload mengikuti form hapus inventaris apa adanya:
     * sumber dana 1.2.02.03, keperluan 5.3.02.01, jenis transaksi 2 (aset keluar).
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'tgl_transaksi' => self::TGL,
            'jenis_transaksi' => '2',
            'sumber_dana' => '1.2.02.03',
            'disimpan_ke' => '5.3.02.01',
            'nama_barang' => self::ID_INV.'#'.self::UNIT_AWAL.'#1',
            'alasan' => 'rusak',
            'unit' => (string) self::UNIT_AWAL,
            // Form mengirim `harsat` = NB per unit (0.333333… × 3 unit ≈ 1).
            'harsat' => (string) (1 / self::UNIT_AWAL),
            'harga_jual' => '1.00',
            '_nilai_buku' => '1.00',
            'relasi' => '',
        ], $overrides);
    }

    private function submit(array $overrides = []): array
    {
        $this->assertDatabaseCount('activity_logs', 0);
        $response = $this->postJson('/transaksi', $this->payload($overrides));
        $response->assertOk()->assertJsonPath('success', true);

        return $response->json();
    }

    /** Penghapusan PENUH: 3 dari 3 unit → jurnal wajib ada. */
    public function test_rusak_penuh_membuat_jurnal_penghapusan(): void
    {
        $hasil = $this->submit();

        $this->assertTrue($hasil['success'] ?? false, 'Response harus success:true');
        $this->assertNotSame('', $hasil['view'] ?? '', 'View notifikasi tidak boleh kosong');

        $trx = DB::table('transaksi_'.self::LOKASI)->get();

        $this->assertCount(1, $trx, 'Tepat satu jurnal penghapusan harus dibuat');
        $this->assertSame('5.3.02.01', $trx[0]->rekening_debit);
        $this->assertSame('1.2.02.03', $trx[0]->rekening_kredit);
        $this->assertSame(self::TGL_DB, substr((string) $trx[0]->tgl_transaksi, 0, 10));
        $this->assertEqualsWithDelta(1.0, (float) $trx[0]->jumlah, 0.0001, 'Nilai buku aset habis umur = 1');
        $this->assertStringContainsString('karena rusak', (string) $trx[0]->keterangan_transaksi);
        $this->assertMatchesRegularExpression('/^\d{2}\d{4}$/', (string) $trx[0]->kode, 'Jurnal penghapusan wajib punya kode transaksi.');

        $inv = DB::table('inventaris_'.self::LOKASI)->where('id', self::ID_INV)->first();
        $this->assertSame('Rusak', $inv->status);
        $this->assertSame(self::TGL_DB, substr((string) $inv->tgl_validasi, 0, 10));
    }

    /** Penghapusan SEBAGIAN: 1 dari 3 unit → jurnal ada + 2 unit sisa tetap utuh. */
    public function test_rusak_sebagian_membuat_jurnal_dan_sisa_unit_baru(): void
    {
        $hasil = $this->submit(['unit' => '1']);

        $this->assertTrue($hasil['success'] ?? false);
        $this->assertNotSame('', $hasil['view'] ?? '');

        $trx = DB::table('transaksi_'.self::LOKASI)->get();
        $this->assertCount(1, $trx, 'Jurnal penghapusan sebagian wajib dibuat');
        $this->assertStringContainsString('Penghapusan 1 unit', (string) $trx[0]->keterangan_transaksi);

        $asal = DB::table('inventaris_'.self::LOKASI)->where('id', self::ID_INV)->first();
        $this->assertSame(2, (int) $asal->unit, 'Unit asal berkurang menjadi 2');

        $baru = DB::table('inventaris_'.self::LOKASI)
            ->where('id', '!=', self::ID_INV)->get();
        $this->assertCount(1, $baru, 'Satu baris inventaris baru untuk unit rusak');
        $this->assertSame('Rusak', $baru[0]->status);
        $this->assertSame(1, (int) $baru[0]->unit);
    }

    /**
     * Alasan lain TIDAK boleh berubah perilakunya: `revaluasi` tetap membuat
     * jurnal revaluasi (bukan penghapusan biasa) dan tidak menandai barang rusak.
     */
    public function test_revaluasi_tetap_memakai_jalur_revaluasi(): void
    {
        $hasil = $this->submit([
            'alasan' => 'revaluasi',
            'harga_jual' => '900000',
            '_nilai_buku' => '1',
            'unit' => (string) self::UNIT_AWAL,
        ]);

        $this->assertTrue($hasil['success'] ?? false);

        $trx = DB::table('transaksi_'.self::LOKASI)->orderBy('idt')->get();
        $this->assertGreaterThanOrEqual(2, $trx->count(), 'Penghapusan + revaluasi');

        $debit = $trx->pluck('rekening_debit')->all();
        $this->assertContains('4.3.01.01', $trx->pluck('rekening_kredit')->all(), 'Jurnal selisih revaluasi tetap ada');
        $this->assertContains('5.3.02.01', $debit);
        $kodeRevaluasi = $trx->pluck('kode')->all();
        $this->assertNotNull($kodeRevaluasi[0], 'Jurnal revaluasi wajib punya kode.');
        $this->assertCount(1, array_unique($kodeRevaluasi), 'Penghapusan + revaluasi satu aksi memakai satu kode.');

        $baru = DB::table('inventaris_'.self::LOKASI)->where('id', '!=', self::ID_INV)->first();
        $this->assertSame('Baik', $baru->status, 'Revaluasi menghasilkan aset berstatus Baik');

        $view = $hasil['view'];
        foreach ([
            '17 November 2026', '5.3.02.01', '1.2.02.03', '- Rp. 1.00', '+ Rp. 1.00',
            'Penghapusan 3 unit', 'karena revaluasi', '/transaksi/dokumen/bm/1',
        ] as $expected) {
            $this->assertStringContainsString($expected, $view);
        }
        foreach (['4.3.01.01', 'Pendapatan revaluasi Aset', '899,999.00'] as $unexpected) {
            $this->assertStringNotContainsString($unexpected, $view);
        }
        $this->assertGreaterThan(0, DB::table('activity_logs')->count());
    }

    /** Alasan `dijual` tetap memakai jurnal penjualan (kas + pendapatan lain). */
    public function test_dijual_tetap_memakai_jurnal_penjualan(): void
    {
        $hasil = $this->submit([
            'alasan' => 'dijual',
            'harga_jual' => '500000',
            'unit' => (string) self::UNIT_AWAL,
        ]);

        $this->assertTrue($hasil['success'] ?? false);

        $trx = DB::table('transaksi_'.self::LOKASI)->get();
        $this->assertCount(2, $trx, 'Penghapusan + penjualan');

        $kredit = $trx->pluck('rekening_kredit')->all();
        $this->assertContains('4.2.01.04', $kredit, 'Pendapatan penjualan aset tetap wajib ada');
        $kodeJual = $trx->pluck('kode')->all();
        $this->assertNotNull($kodeJual[0], 'Jurnal penjualan wajib punya kode.');
        $this->assertCount(1, array_unique($kodeJual), 'Penghapusan + penjualan satu aksi memakai satu kode.');

        $view = $hasil['view'];
        foreach ([
            '17 November 2026', '1.1.01.01 - Kas', '4.2.01.04 - Pendapatan Penjualan Aset Tetap',
            '- Rp. 500,000.00', '+ Rp. 500,000.00', 'Penjualan 3 unit',
            '/transaksi/dokumen/kuitansi/2', '/transaksi/dokumen/bkm/2',
        ] as $expected) {
            $this->assertStringContainsString($expected, $view);
        }
        foreach (['5.3.02.01', '1.2.02.03', 'Beban Penghapusan', 'Rp. 1.00'] as $unexpected) {
            $this->assertStringNotContainsString($unexpected, $view);
        }
        $this->assertGreaterThan(0, DB::table('activity_logs')->count());
    }
}
