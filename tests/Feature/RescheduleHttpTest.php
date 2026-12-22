<?php

namespace Tests\Feature;

use App\Models\PinjamanKelompok;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RescheduleHttpTest extends TestCase
{
    private const LOKASI = 107;

    protected function setUp(): void
    {
        set_error_handler(function ($errno) {
            return $errno === E_DEPRECATED || $errno === E_USER_DEPRECATED;
        });

        parent::setUp();

        config([
            'app.debug' => true,
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'tenant.suffix' => '_'.self::LOKASI,
        ]);
        DB::purge('sqlite');

        foreach (['mysql', 'mysql_b'] as $connection) {
            config(["database.connections.{$connection}" => config('database.connections.sqlite')]);
            DB::purge($connection);
            foreach (['kecamatan' => ['web_kec', 'web_alternatif'], 'kabupaten' => ['web_kab', 'web_kab_alternatif']] as $table => $columns) {
                Schema::connection($connection)->create($table, function (Blueprint $table) use ($columns) {
                    $table->increments('id');
                    foreach ($columns as $column) {
                        $table->string($column)->nullable();
                    }
                });
            }
        }

        $this->createTable('users', ['uname', 'namadepan', 'namabelakang', 'lokasi']);
        $this->createTable('kecamatan', ['kd_kec', 'pembulatan', 'batas_angsuran']);
        $this->createTable('desa', ['kd_desa', 'nama_desa', 'sebutan', 'jadwal_angsuran_desa']);
        $this->createTable('sebutan_desa', ['sebutan_desa']);
        $this->createTable('kelompok_107', ['nama_kelompok', 'kd_kelompok', 'alamat_kelompok', 'desa']);
        $this->createTable('sistem_angsuran', ['nama_sistem', 'sistem']);
        $this->createTable('jenis_produk_pinjaman', ['nama_jpp']);
        $this->createTable('jenis_jasa', ['nama_jj']);
        $this->createTable('status_pinjaman', ['kd_status', 'nama_status', 'warna_status']);
        $this->createTable('dokumen_pinjaman', ['urutan']);
        $this->createTable('admin_invoice', ['lokasi', 'status', 'tgl_invoice']);
        $this->createTable('whatsapp', ['lokasi']);
        $this->createTable('pinjaman_kelompok_107', [
            'id_kel', 'pinjaman_ke', 'jenis_pp', 'tgl_proposal', 'tgl_verifikasi', 'tgl_dana',
            'tgl_tunggu', 'tgl_cair', 'tgl_lunas', 'proposal', 'verifikasi', 'alokasi', 'spk_no',
            'sumber', 'jenis_jasa', 'jangka', 'pros_jasa', 'sistem_angsuran', 'sa_jasa', 'status',
            'catatan_verifikasi', 'wt_cair', 'lu', 'user_id', 'struktur_kelompok', 'pembulatan',
        ]);
        $this->createTable('pinjaman_anggota_107', ['id_pinkel', 'id_angg', 'status', 'tgl_lunas', 'lu', 'user_id']);
        $this->createTable('rencana_angsuran_107', [
            'loan_id', 'angsuran_ke', 'jatuh_tempo', 'wajib_pokok', 'wajib_jasa',
            'target_pokok', 'target_jasa', 'lu', 'id_user',
        ]);
        $this->createTable('real_angsuran_107', [
            'loan_id', 'tgl_transaksi', 'realisasi_pokok', 'realisasi_jasa', 'sum_pokok', 'sum_jasa',
            'saldo_pokok', 'saldo_jasa', 'tunggakan_pokok', 'tunggakan_jasa', 'lu', 'id_user',
        ]);
        $this->createTable('transaksi_107', [
            'kode', 'tgl_transaksi', 'rekening_debit', 'rekening_kredit', 'idtp', 'id_pinj', 'id_pinj_i',
            'keterangan_transaksi', 'relasi', 'jumlah', 'urutan', 'id_user', 'created_at', 'updated_at', 'deleted_at',
        ], 'idt');
        $this->createTable('activity_logs', [
            'kecamatan_id', 'wilayah_nama', 'aktor_id', 'aktor_nama', 'aktor_username', 'aktor_guard',
            'aksi', 'metode', 'tabel', 'entitas', 'record_id', 'data_lama', 'data_baru', 'kondisi',
            'ip_address', 'user_agent', 'method', 'route', 'url', 'koneksi', 'created_at',
        ]);

        DB::table('users')->insert(['id' => 1, 'uname' => 'superadmin', 'lokasi' => self::LOKASI]);
        DB::table('kecamatan')->insert(['id' => self::LOKASI, 'pembulatan' => '100', 'batas_angsuran' => 0]);
        DB::table('desa')->insert(['id' => 1, 'kd_desa' => '001', 'nama_desa' => 'Desa Uji', 'sebutan' => 1, 'jadwal_angsuran_desa' => 0]);
        DB::table('sebutan_desa')->insert(['id' => 1, 'sebutan_desa' => 'Desa']);
        DB::table('kelompok_107')->insert(['id' => 1, 'nama_kelompok' => 'Kelompok Uji', 'kd_kelompok' => 'K001', 'desa' => '001']);
        DB::table('sistem_angsuran')->insert(['id' => 1, 'nama_sistem' => 'Bulanan', 'sistem' => 1]);
        DB::table('jenis_produk_pinjaman')->insert(['id' => 1, 'nama_jpp' => 'SPP']);
        DB::table('jenis_jasa')->insert(['id' => 1, 'nama_jj' => 'Flat']);
        DB::table('status_pinjaman')->insert(['id' => 1, 'kd_status' => 'A', 'nama_status' => 'Aktif', 'warna_status' => 'success']);
        DB::table('pinjaman_kelompok_107')->insert([
            'id' => 41, 'id_kel' => 1, 'pinjaman_ke' => 1, 'jenis_pp' => 1, 'status' => 'A',
            'tgl_proposal' => '2026-01-01', 'tgl_cair' => '2026-01-01', 'alokasi' => 1200000,
            'jenis_jasa' => 1, 'jangka' => 12, 'pros_jasa' => 12, 'sistem_angsuran' => 1, 'sa_jasa' => 1,
            'wt_cair' => '09:00_Kantor',
        ]);
        DB::table('pinjaman_anggota_107')->insert(['id' => 7, 'id_pinkel' => 41, 'id_angg' => 1, 'status' => 'A']);
        DB::table('activity_logs')->insert(['id' => 500, 'aksi' => 'insert', 'tabel' => 'fixture']);

        $this->actingAs(User::findOrFail(1))->withSession([
            'lokasi' => self::LOKASI,
            'tombol' => [],
            'menu' => [],
            'akses_menu' => [],
            'config' => json_encode([
                'sidebarColor' => 'primary', 'darkMode' => '', 'sidebarMini' => '',
                'sidebarType' => 'bg-gradient-dark', 'navbarFixed' => '',
            ]),
        ]);
    }

    protected function tearDown(): void
    {
        foreach (['sqlite', 'mysql', 'mysql_b'] as $connection) {
            DB::purge($connection);
        }
        parent::tearDown();
        restore_error_handler();
    }

    private function createTable(string $name, array $columns, string $primaryKey = 'id'): void
    {
        Schema::create($name, function (Blueprint $table) use ($columns, $primaryKey) {
            $table->increments($primaryKey);
            foreach ($columns as $column) {
                $table->text($column)->nullable();
            }
        });
    }

    public function test_submit_rescedule_mengarahkan_ke_detail_pinjaman_baru_yang_valid(): void
    {
        $response = $this->postJson('/perguliran/rescedule', [
            'id' => 41, 'tgl_resceduling' => '01/06/2026', '_pengajuan' => 600000,
            'sistem_angsuran_pokok' => 1, 'sistem_angsuran_jasa' => 1,
            'jangka' => 6, 'pros_jasa' => 6, 'spk' => 'RESC-001',
        ]);

        $response->assertOk()->assertJson(['success' => true, 'status' => 'A']);
        $pinjaman = PinjamanKelompok::where('spk_no', 'RESC-001')->firstOrFail();
        $this->assertGreaterThan(0, $response->json('id'));
        $this->assertSame((int) $pinjaman->id, (int) $response->json('id'));
        $this->assertNotSame(41, (int) $pinjaman->id);
        $this->assertDatabaseHas('pinjaman_kelompok_107', ['id' => 41, 'status' => 'R', 'tgl_lunas' => '2026-06-01']);
        $this->assertSame('A', $pinjaman->status);
        $this->assertSame(600000, (int) $pinjaman->alokasi);
        $this->assertSame(2, (int) $pinjaman->pinjaman_ke);
        $this->assertSame('2026-06-01', $pinjaman->tgl_proposal);
        $this->assertNotEmpty($pinjaman->lu);
        $this->assertDatabaseCount('pinjaman_kelompok_107', 2);
        $this->assertDatabaseHas('pinjaman_anggota_107', ['id' => 7, 'id_pinkel' => 41, 'status' => 'R', 'tgl_lunas' => '2026-06-01']);
        $this->assertSame(0, $pinjaman->pinjaman_anggota()->count());
        $this->assertSame(7, $pinjaman->ra()->count());
        $this->assertSame(600000, (int) $pinjaman->ra()->sum('wajib_pokok'));
        $this->assertDatabaseHas('real_angsuran_107', ['loan_id' => 41, 'realisasi_pokok' => 600000]);
        $this->assertDatabaseHas('transaksi_107', [
            'id_pinj' => $pinjaman->id,
            'keterangan_transaksi' => 'Pencairan Resc Kelompok Uji ('.$pinjaman->id.')',
        ]);
        $this->assertSame(2, DB::table('transaksi_107')->count());
        $codes = DB::table('transaksi_107')->pluck('kode')->unique();
        $this->assertCount(1, $codes);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $codes->first());
        $this->assertDatabaseHas('activity_logs', ['tabel' => 'pinjaman_kelompok_107', 'aksi' => 'insert', 'record_id' => $pinjaman->id]);

        $this->get('/detail/'.$response->json('id'))
            ->assertOk()
            ->assertViewIs('perguliran.detail')
            ->assertViewHas('perguliran', fn ($model) => (int) $model->id === (int) $pinjaman->id)
            ->assertSee('Loan ID. '.$pinjaman->id);
    }
}
