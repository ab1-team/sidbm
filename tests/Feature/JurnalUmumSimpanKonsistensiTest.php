<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JurnalUmumSimpanKonsistensiTest extends TestCase
{
    private const LOKASI = 446;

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
            'tenant.is_kab' => false,
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->integer('lokasi');
        });
        Schema::create('kecamatan', function (Blueprint $table) {
            $table->increments('id');
            $table->date('tgl_pakai');
        });
        Schema::create('rekening_'.self::LOKASI, function (Blueprint $table) {
            $table->increments('id');
            $table->string('kode_akun');
            $table->string('nama_akun');
        });
        Schema::create('transaksi_'.self::LOKASI, function (Blueprint $table) {
            $table->increments('idt');
            $table->string('kode', 6);
            $table->date('tgl_transaksi');
            $table->string('rekening_debit');
            $table->string('rekening_kredit');
            $table->integer('idtp')->default(0);
            $table->integer('id_pinj')->default(0);
            $table->integer('id_pinj_i')->default(0);
            $table->string('keterangan_transaksi');
            $table->string('relasi')->default('');
            $table->decimal('jumlah', 18, 2);
            $table->integer('urutan')->default(0);
            $table->integer('id_user');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('inventaris_'.self::LOKASI, function (Blueprint $table) {
            $table->increments('id');
            $table->integer('lokasi');
            $table->string('nama_barang');
            $table->date('tgl_beli');
            $table->integer('unit');
            $table->decimal('harsat', 18, 2);
            $table->integer('umur_ekonomis');
            $table->integer('jenis');
            $table->integer('kategori');
            $table->string('status');
            $table->date('tgl_validasi');
        });

        DB::table('users')->insert(['id' => 1, 'name' => 'Uji Jurnal', 'lokasi' => self::LOKASI]);
        DB::table('kecamatan')->insert(['id' => self::LOKASI, 'tgl_pakai' => '2018-01-01']);
        DB::table('rekening_'.self::LOKASI)->insert([
            ['kode_akun' => '1.1.01.01', 'nama_akun' => 'Kas Tunai'],
            ['kode_akun' => '4.1.01.01', 'nama_akun' => 'Pendapatan Jasa Piutang SPP'],
            ['kode_akun' => '5.1.01.01', 'nama_akun' => 'Beban Operasional'],
            ['kode_akun' => '1.2.02.03', 'nama_akun' => 'Akumulasi Penyusutan Inventaris'],
            ['kode_akun' => '5.3.02.01', 'nama_akun' => 'Beban Penghapusan Aset Tetap'],
            ['kode_akun' => '4.2.01.04', 'nama_akun' => 'Pendapatan Penjualan Aset Tetap'],
            ['kode_akun' => '4.3.01.01', 'nama_akun' => 'Pendapatan Revaluasi Aset'],
        ]);
        DB::table('transaksi_'.self::LOKASI)->insert([
            'idt' => 1,
            'kode' => '190001',
            'tgl_transaksi' => '2019-01-07',
            'rekening_debit' => '1.1.01.01',
            'rekening_kredit' => '4.1.01.01',
            'keterangan_transaksi' => 'Transaksi lama tidak terkait',
            'jumlah' => 915000,
            'id_user' => 1,
        ]);
        DB::table('inventaris_'.self::LOKASI)->insert([
            'id' => 15,
            'lokasi' => self::LOKASI,
            'nama_barang' => 'Kursi Uji',
            'tgl_beli' => '2019-01-07',
            'unit' => 3,
            'harsat' => 300000,
            'umur_ekonomis' => 48,
            'jenis' => 2,
            'kategori' => 3,
            'status' => 'Baik',
            'tgl_validasi' => '2019-01-07',
        ]);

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
        $this->withSession(['lokasi' => self::LOKASI]);
        $this->actingAs(User::findOrFail(1));
        $this->travelTo(now()->setDate(2026, 12, 22));
    }

    protected function tearDown(): void
    {
        restore_error_handler();

        parent::tearDown();
    }

    public function test_simpan_jurnal_menampilkan_input_bukan_transaksi_lama(): void
    {
        $this->assertDatabaseCount('activity_logs', 0);

        $response = $this->postJson('/transaksi', [
            'tgl_transaksi' => '22/12/2026',
            'jenis_transaksi' => '2',
            'sumber_dana' => '1.1.01.01',
            'disimpan_ke' => '5.1.01.01',
            'nominal' => '3,444,334.34',
            'keterangan' => 'Pembayaran operasional Desember',
            'relasi' => 'Penerima uji',
        ]);

        $response->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseHas('transaksi_'.self::LOKASI, [
            'idt' => 2,
            'kode' => '260001',
            'tgl_transaksi' => '2026-12-22',
            'rekening_debit' => '5.1.01.01',
            'rekening_kredit' => '1.1.01.01',
            'jumlah' => 3444334.34,
            'keterangan_transaksi' => 'Pembayaran operasional Desember',
            'relasi' => 'Penerima uji',
            'id_user' => 1,
        ]);
        $this->assertDatabaseCount('transaksi_'.self::LOKASI, 2);
        $this->assertDatabaseHas('transaksi_'.self::LOKASI, [
            'idt' => 1,
            'kode' => '190001',
            'tgl_transaksi' => '2019-01-07',
            'rekening_debit' => '1.1.01.01',
            'rekening_kredit' => '4.1.01.01',
            'jumlah' => 915000,
            'keterangan_transaksi' => 'Transaksi lama tidak terkait',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'id' => 1,
            'aksi' => 'insert',
            'tabel' => 'transaksi_'.self::LOKASI,
            'record_id' => '2',
        ]);
        $this->assertDatabaseCount('activity_logs', 1);

        $html = $response->json('view');
        foreach ([
            '22 Desember 2026', '1.1.01.01 - Kas Tunai',
            '5.1.01.01 - Beban Operasional', 'Pembayaran operasional Desember',
            '- Rp. 3,444,334.34', '+ Rp. 3,444,334.34',
            '/transaksi/dokumen/kuitansi/2',
        ] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        foreach ([
            '07 Januari 2019', '915,000.00', 'Pendapatan Jasa Piutang SPP',
            'Transaksi lama tidak terkait', '/transaksi/dokumen/kuitansi/1',
        ] as $unexpected) {
            $this->assertStringNotContainsString($unexpected, $html);
        }
    }

    public function test_simpan_berurutan_menampilkan_transaksi_dari_request_masing_masing(): void
    {
        $payload = [
            'tgl_transaksi' => '22/12/2026',
            'jenis_transaksi' => '2',
            'sumber_dana' => '1.1.01.01',
            'disimpan_ke' => '5.1.01.01',
            'nominal' => '3,444,334.34',
            'keterangan' => 'Pembayaran pertama Desember',
            'relasi' => 'Penerima pertama',
        ];

        $pertama = $this->postJson('/transaksi', $payload);
        $pertama->assertOk()->assertJsonPath('success', true);

        $payload['nominal'] = '1,234.56';
        $payload['keterangan'] = 'Pembayaran kedua Desember';
        $payload['relasi'] = 'Penerima kedua';

        $kedua = $this->postJson('/transaksi', $payload);
        $kedua->assertOk()->assertJsonPath('success', true);

        foreach ([
            [2, '260001', 3444334.34, 'Pembayaran pertama Desember', 'Penerima pertama'],
            [3, '260002', 1234.56, 'Pembayaran kedua Desember', 'Penerima kedua'],
        ] as [$idt, $kode, $jumlah, $keterangan, $relasi]) {
            $this->assertDatabaseHas('transaksi_'.self::LOKASI, [
                'idt' => $idt,
                'kode' => $kode,
                'tgl_transaksi' => '2026-12-22',
                'rekening_debit' => '5.1.01.01',
                'rekening_kredit' => '1.1.01.01',
                'jumlah' => $jumlah,
                'keterangan_transaksi' => $keterangan,
                'relasi' => $relasi,
                'id_user' => 1,
            ]);
            $this->assertDatabaseHas('activity_logs', [
                'aksi' => 'insert',
                'tabel' => 'transaksi_'.self::LOKASI,
                'record_id' => (string) $idt,
            ]);
        }
        $this->assertDatabaseCount('transaksi_'.self::LOKASI, 3);
        $this->assertDatabaseCount('activity_logs', 2);

        $this->assertStringContainsString('Pembayaran pertama Desember', $pertama->json('view'));
        $this->assertStringContainsString('/transaksi/dokumen/kuitansi/2', $pertama->json('view'));

        $html = $kedua->json('view');
        foreach ([
            '22 Desember 2026', '1.1.01.01 - Kas Tunai', '5.1.01.01 - Beban Operasional',
            'Pembayaran kedua Desember', '- Rp. 1,234.56', '+ Rp. 1,234.56',
            '/transaksi/dokumen/kuitansi/3',
        ] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        foreach ([
            '07 Januari 2019', '915,000.00', 'Transaksi lama tidak terkait',
            'Pembayaran pertama Desember', '3,444,334.34', '/transaksi/dokumen/kuitansi/2',
        ] as $unexpected) {
            $this->assertStringNotContainsString($unexpected, $html);
        }
    }

    public function test_simpan_inventaris_dijual_menampilkan_jurnal_penjualan_dengan_activity_logs(): void
    {
        $response = $this->postJson('/transaksi', $this->payloadInventaris('dijual'));

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('msg', 'Penjualan 1 unit Kursi Uji');
        $this->assertDatabaseHas('transaksi_'.self::LOKASI, [
            'idt' => 3,
            'kode' => '260001',
            'tgl_transaksi' => '2026-12-22',
            'rekening_debit' => '1.1.01.01',
            'rekening_kredit' => '4.2.01.04',
            'jumlah' => 900000,
            'keterangan_transaksi' => 'Penjualan 1 unit Kursi Uji (15)',
            'relasi' => 'Pembeli uji',
            'id_user' => 1,
        ]);
        $this->assertJurnalInventarisTercatat('dijual', '4.2.01.04', 900000);

        $html = $response->json('view');
        foreach ([
            '22 Desember 2026', '1.1.01.01 - Kas Tunai',
            '4.2.01.04 - Pendapatan Penjualan Aset Tetap',
            'Penjualan 1 unit Kursi Uji (15)',
            '- Rp. 900,000.00', '+ Rp. 900,000.00',
            '/transaksi/dokumen/kuitansi/3', '/transaksi/dokumen/bkm/3',
        ] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        foreach ([
            '07 Januari 2019', '915,000.00', 'Transaksi lama tidak terkait',
            'Penghapusan 1 unit Kursi Uji', 'Beban Penghapusan Aset Tetap',
            'Rp. 1.00', '/transaksi/dokumen/bm/2',
        ] as $unexpected) {
            $this->assertStringNotContainsString($unexpected, $html);
        }
    }

    public function test_simpan_inventaris_revaluasi_tetap_menampilkan_jurnal_penghapusan_dengan_activity_logs(): void
    {
        $response = $this->postJson('/transaksi', $this->payloadInventaris('revaluasi'));

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('msg', 'Penghapusan 1 unit Kursi Uji karena revaluasi');
        $this->assertJurnalInventarisTercatat('revaluasi', '4.3.01.01', 899999);

        $html = $response->json('view');
        foreach ([
            '22 Desember 2026', '5.3.02.01 - Beban Penghapusan Aset Tetap',
            '1.2.02.03 - Akumulasi Penyusutan Inventaris',
            'Penghapusan 1 unit Kursi Uji (15) karena revaluasi',
            '- Rp. 1.00', '+ Rp. 1.00', '/transaksi/dokumen/bm/2',
        ] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        foreach ([
            '07 Januari 2019', '915,000.00', 'Transaksi lama tidak terkait',
            'Pendapatan Revaluasi Aset', '899,999.00', '900,000.00',
            '/transaksi/dokumen/bkm/3', '/transaksi/dokumen/kuitansi/',
        ] as $unexpected) {
            $this->assertStringNotContainsString($unexpected, $html);
        }
    }

    private function payloadInventaris(string $alasan): array
    {
        return [
            'tgl_transaksi' => '22/12/2026',
            'jenis_transaksi' => '2',
            'sumber_dana' => '1.2.02.03',
            'disimpan_ke' => '5.3.02.01',
            'nama_barang' => '15#3#1',
            'alasan' => $alasan,
            'unit' => '1',
            'harsat' => '1',
            'harga_jual' => '900,000.00',
            '_nilai_buku' => '1',
            'relasi' => 'Pembeli uji',
        ];
    }

    private function assertJurnalInventarisTercatat(string $alasan, string $rekeningKredit, int $jumlah): void
    {
        $this->assertDatabaseCount('transaksi_'.self::LOKASI, 3);
        $this->assertDatabaseHas('transaksi_'.self::LOKASI, [
            'idt' => 2,
            'kode' => '260001',
            'tgl_transaksi' => '2026-12-22',
            'rekening_debit' => '5.3.02.01',
            'rekening_kredit' => '1.2.02.03',
            'jumlah' => 1,
            'keterangan_transaksi' => 'Penghapusan 1 unit Kursi Uji (15) karena '.$alasan,
        ]);
        $this->assertDatabaseHas('transaksi_'.self::LOKASI, [
            'idt' => 3,
            'kode' => '260001',
            'tgl_transaksi' => '2026-12-22',
            'rekening_debit' => '1.1.01.01',
            'rekening_kredit' => $rekeningKredit,
            'jumlah' => $jumlah,
        ]);
        foreach ([2, 3] as $idt) {
            $this->assertDatabaseHas('activity_logs', [
                'aksi' => 'insert',
                'tabel' => 'transaksi_'.self::LOKASI,
                'record_id' => (string) $idt,
            ]);
        }
    }
}
