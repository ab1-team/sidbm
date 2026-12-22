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

        DB::table('users')->insert(['id' => 1, 'name' => 'Uji Jurnal', 'lokasi' => self::LOKASI]);
        DB::table('kecamatan')->insert(['id' => self::LOKASI, 'tgl_pakai' => '2018-01-01']);
        DB::table('rekening_'.self::LOKASI)->insert([
            ['kode_akun' => '1.1.01.01', 'nama_akun' => 'Kas Tunai'],
            ['kode_akun' => '4.1.01.01', 'nama_akun' => 'Pendapatan Jasa Piutang SPP'],
            ['kode_akun' => '5.1.01.01', 'nama_akun' => 'Beban Operasional'],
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
}
