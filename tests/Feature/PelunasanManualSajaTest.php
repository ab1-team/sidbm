<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\AngsuranController as ApiAngsuranController;
use App\Http\Controllers\PinjamanKelompokController;
use App\Http\Controllers\TransaksiController;
use App\Models\PinjamanKelompok;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Session;
use Tests\TestCase;

/**
 * Regresi: pelunasan TIDAK boleh otomatis saat saldo pokok habis.
 *
 * Pelunasan (status L + tgl_lunas) hanya terjadi lewat aksi klik manual admin
 * (Validasi Lunas). Pinjaman yang saldo pokoknya sudah 0 tetap berstatus A dan
 * tetap tampil di tab Aktif sampai admin memvalidasi lunas.
 */
class PelunasanManualSajaTest extends TestCase
{
    private const LOKASI = 107;

    private const PINJEL_ID = 1;

    private ?string $tenantDbFile = null;

    protected function setUp(): void
    {
        // Vendor Laravel 10 lama memicu deprecation PHP 8.4 (implicitly nullable)
        // saat kelasnya dimuat pertama kali; redam agar tidak dihitung sebagai
        // kegagalan tes, bukan bagian dari perilaku yang diuji.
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

        $this->buildSchema();
        $this->seedData();

        Session::put('lokasi', self::LOKASI);
        $this->actingAs(User::find(1));
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        restore_error_handler();

        if ($this->tenantDbFile !== null && file_exists($this->tenantDbFile)) {
            @unlink($this->tenantDbFile);
            $this->tenantDbFile = null;
        }
    }

    /**
     * Koneksi mysql/mysql_b di-overlay ke sqlite agar middleware IdentifyTenant
     * (TenantResolver + AdminInvoice) dapat berjalan di tes HTTP-level.
     */
    private function siapkanKoneksiTenantUntukHttp(): void
    {
        $this->tenantDbFile = tempnam(sys_get_temp_dir(), 'sidbm_tenant').'.sqlite';
        touch($this->tenantDbFile);

        foreach (['mysql', 'mysql_b'] as $connection) {
            config([
                "database.connections.{$connection}.driver" => 'sqlite',
                "database.connections.{$connection}.database" => $this->tenantDbFile,
            ]);
            DB::purge($connection);
        }

        Schema::connection('mysql')->create('kecamatan', function (Blueprint $t) {
            $t->increments('id');
            $t->string('web_kec')->nullable();
            $t->string('web_alternatif')->nullable();
        });
        Schema::connection('mysql')->create('kabupaten', function (Blueprint $t) {
            $t->increments('id');
            $t->string('web_kab')->nullable();
            $t->string('web_kab_alternatif')->nullable();
        });
        Schema::connection('mysql')->create('admin_invoice', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('lokasi')->nullable();
            $t->string('status')->nullable();
            $t->date('tgl_invoice')->nullable();
            $t->date('tgl_lunas')->nullable();
        });
    }

    private function buildSchema(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->increments('id');
            $t->string('uname')->nullable();
            $t->string('name')->nullable();
            $t->string('email')->nullable();
            $t->string('password')->nullable();
            $t->integer('lokasi')->nullable();
            $t->string('namadepan')->nullable();
            $t->string('namabelakang')->nullable();
            $t->string('hp')->nullable();
        });

        Schema::create('kecamatan', function (Blueprint $t) {
            $t->increments('id');
            $t->char('kd_kec', 10)->nullable();
            $t->string('pembulatan')->nullable();
            $t->text('whatsapp')->nullable();
        });

        Schema::create('desa', function (Blueprint $t) {
            $t->increments('id');
            $t->char('kd_desa', 10)->nullable();
            $t->char('kd_kec', 10)->nullable();
            $t->string('nama_desa')->nullable();
            $t->integer('sebutan')->nullable();
            $t->integer('jadwal_angsuran_desa')->default(0);
        });

        Schema::create('sebutan_desa', function (Blueprint $t) {
            $t->increments('id');
            $t->string('sebutan_desa')->nullable();
        });

        Schema::create('kabupaten', function (Blueprint $t) {
            $t->increments('id');
            $t->char('kd_kab', 10)->nullable();
        });

        Schema::create('kelompok_'.self::LOKASI, function (Blueprint $t) {
            $t->increments('id');
            $t->char('kd_kelompok', 20)->nullable();
            $t->string('nama_kelompok')->nullable();
            $t->string('alamat_kelompok')->nullable();
            $t->char('desa', 10)->nullable();
            $t->string('telpon')->nullable();
        });

        Schema::create('jenis_produk_pinjaman', function (Blueprint $t) {
            $t->increments('id');
            $t->string('nama_jpp')->nullable();
        });

        Schema::create('status_pinjaman', function (Blueprint $t) {
            $t->increments('id');
            $t->string('kd_status')->nullable();
            $t->string('nama_status')->nullable();
            $t->string('warna_status')->nullable();
        });

        Schema::create('sistem_angsuran', function (Blueprint $t) {
            $t->increments('id');
            $t->string('nama_sistem')->nullable();
            $t->integer('sistem')->default(1);
        });

        Schema::create('whatsapp', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('lokasi')->nullable();
            $t->string('instance_name')->nullable();
        });

        Schema::create('api_endpoint', function (Blueprint $t) {
            $t->increments('id');
        });

        Schema::create('pinjaman_kelompok_'.self::LOKASI, function (Blueprint $t) {
            $t->increments('id');
            $t->integer('id_kel')->nullable();
            $t->integer('jenis_pp')->nullable();
            $t->integer('jangka')->nullable();
            $t->float('pros_jasa')->nullable();
            $t->integer('sistem_angsuran')->nullable();
            $t->integer('sa_jasa')->nullable();
            $t->string('jenis_jasa')->nullable();
            $t->string('status')->nullable();
            $t->float('alokasi')->nullable();
            $t->float('proposal')->nullable();
            $t->float('verifikasi')->nullable();
            $t->date('tgl_cair')->nullable();
            $t->date('tgl_proposal')->nullable();
            $t->date('tgl_verifikasi')->nullable();
            $t->date('tgl_lunas')->nullable();
        });

        Schema::create('pinjaman_anggota_'.self::LOKASI, function (Blueprint $t) {
            $t->increments('id');
            $t->integer('id_pinkel')->nullable();
            $t->float('alokasi')->nullable();
            $t->float('pros_jasa')->nullable();
            $t->text('kom_pokok')->nullable();
            $t->text('kom_jasa')->nullable();
            $t->string('status')->nullable();
            $t->date('tgl_lunas')->nullable();
        });

        // Sengaja tanpa kolom `lu`: skema production data_pemanfaat tidak punya
        // kolom itu, sehingga update Validasi Lunas tidak boleh menulisnya.
        Schema::create('data_pemanfaat', function (Blueprint $t) {
            $t->increments('id');
            $t->integer('id_pinkel')->nullable();
            $t->integer('lokasi')->nullable();
            $t->string('status')->nullable();
        });

        Schema::create('rencana_angsuran_'.self::LOKASI, function (Blueprint $t) {
            $t->increments('id');
            $t->integer('loan_id')->nullable();
            $t->integer('angsuran_ke')->nullable();
            $t->date('jatuh_tempo')->nullable();
            $t->float('wajib_pokok')->nullable();
            $t->float('wajib_jasa')->nullable();
            $t->float('target_pokok')->nullable();
            $t->float('target_jasa')->nullable();
            $t->dateTime('lu')->nullable();
            $t->integer('id_user')->nullable();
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
            $t->dateTime('deleted_at')->nullable();
        });
    }

    private function seedData(): void
    {
        DB::table('users')->insert([
            'id' => 1,
            'uname' => 'uji',
            'name' => 'Uji Admin',
            'email' => 'uji@sidbm.test',
            'password' => 'x',
            'lokasi' => self::LOKASI,
            'namadepan' => 'Uji',
            'namabelakang' => 'Admin',
            'hp' => '',
        ]);

        DB::table('kecamatan')->insert([
            'id' => self::LOKASI,
            'kd_kec' => '010',
            'pembulatan' => '500',
            'whatsapp' => json_encode(['angsuran' => 'Angsuran {Nama Kelompok}']),
        ]);

        DB::table('sebutan_desa')->insert([
            'id' => 1,
            'sebutan_desa' => 'Desa',
        ]);

        DB::table('desa')->insert([
            'id' => 1,
            'kd_desa' => '001',
            'kd_kec' => '010',
            'nama_desa' => 'Sukamaju',
            'sebutan' => 1,
            'jadwal_angsuran_desa' => 15,
        ]);

        DB::table('kelompok_'.self::LOKASI)->insert([
            'id' => 1,
            'kd_kelompok' => 'KEL-001',
            'nama_kelompok' => 'Kelompok Makmur',
            'alamat_kelompok' => 'Dusun Krajan',
            'desa' => '001',
            'telpon' => '',
        ]);

        DB::table('jenis_produk_pinjaman')->insert([
            'id' => 1,
            'nama_jpp' => 'SPP',
        ]);

        DB::table('status_pinjaman')->insert([
            ['id' => 1, 'kd_status' => 'A', 'nama_status' => 'Aktif', 'warna_status' => 'success'],
            ['id' => 2, 'kd_status' => 'L', 'nama_status' => 'Lunas', 'warna_status' => 'primary'],
        ]);

        DB::table('sistem_angsuran')->insert([
            'id' => 1,
            'nama_sistem' => 'Bulanan',
            'sistem' => 1,
        ]);

        DB::table('whatsapp')->insert([
            'id' => 1,
            'lokasi' => self::LOKASI,
            'instance_name' => 'uji-instance',
        ]);

        // Pinjaman status A, alokasi 1.000.000, sudah terbayar pokok 900.000.
        DB::table('pinjaman_kelompok_'.self::LOKASI)->insert([
            'id' => self::PINJEL_ID,
            'id_kel' => 1,
            'jenis_pp' => 1,
            'jangka' => 10,
            'pros_jasa' => 10,
            'sistem_angsuran' => 1,
            'sa_jasa' => 1,
            'jenis_jasa' => '1',
            'status' => 'A',
            'alokasi' => 1000000,
            'proposal' => 1000000,
            'verifikasi' => 1000000,
            'tgl_cair' => '2026-01-01',
            'tgl_proposal' => '2026-01-01',
            'tgl_verifikasi' => '2026-01-01',
            'tgl_lunas' => null,
        ]);

        DB::table('rencana_angsuran_'.self::LOKASI)->insert([
            'id' => 1,
            'loan_id' => self::PINJEL_ID,
            'angsuran_ke' => 10,
            'jatuh_tempo' => '2026-02-01',
            'wajib_pokok' => 100000,
            'wajib_jasa' => 100000,
            'target_pokok' => 1000000,
            'target_jasa' => 100000,
        ]);

        // Transaksi angsuran sebelumnya; idtp terakhir = 500 sehingga idtp baru = 501.
        DB::table('transaksi_'.self::LOKASI)->insert([
            'idt' => 1,
            'tgl_transaksi' => '2026-01-01',
            'rekening_debit' => '1.1.02.01',
            'rekening_kredit' => '1.1.03.01',
            'idtp' => 500,
            'id_pinj' => (string) self::PINJEL_ID,
            'id_pinj_i' => '0',
            'keterangan_transaksi' => 'Angs. (P) awal',
            'relasi' => 'Anggota',
            'jumlah' => 900000,
            'urutan' => '0',
            'id_user' => 1,
            'deleted_at' => null,
        ]);

        DB::table('real_angsuran_'.self::LOKASI)->insert([
            'id' => 1,
            'loan_id' => (string) self::PINJEL_ID,
            'tgl_transaksi' => '2026-01-01',
            'realisasi_pokok' => 900000,
            'realisasi_jasa' => 0,
            'sum_pokok' => 900000,
            'sum_jasa' => 0,
            'saldo_pokok' => 100000,
            'saldo_jasa' => 100000,
            'tunggakan_pokok' => 0,
            'tunggakan_jasa' => 0,
            'lu' => '2026-01-01 00:00:00',
            'id_user' => 1,
        ]);
    }

    private function bindRequest(Request $request): void
    {
        $request->setUserResolver(fn () => User::find(1));
        app()->instance('request', $request);
    }

    private function assertMasihAktif(): void
    {
        $pinkel = DB::table('pinjaman_kelompok_'.self::LOKASI)
            ->where('id', self::PINJEL_ID)
            ->first();

        $this->assertSame('A', $pinkel->status, 'Pinjaman tidak boleh otomatis menjadi L.');
        $this->assertNull($pinkel->tgl_lunas, 'tgl_lunas tidak boleh diisi otomatis.');

        $last = DB::table('real_angsuran_'.self::LOKASI)
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($last, 'Real angsuran penutup harus tercatat.');
        $this->assertLessThanOrEqual(0.0, (float) $last->saldo_pokok, 'Cicilan penutup harus membuat saldo_pokok <= 0.');
    }

    /** (a) Jalur web: cicilan penutup saldo pokok tetap A, tidak auto-lunas. */
    public function test_angsuran_web_penutup_saldo_pokok_tidak_melunasi_otomatis(): void
    {
        $request = DynamicRequest::create('/transaksi/angsuran', 'POST', [
            'id' => self::PINJEL_ID,
            'tgl_transaksi' => '01/02/2026',
            'tgl_pakai_aplikasi' => '01/01/2026',
            'pokok' => '100000',
            'jasa' => '100000',
            'denda' => '0',
            'total_pokok_anggota' => '0',
            'total_jasa_anggota' => '0',
            'total_denda_anggota' => '0',
            'tujuan' => '1.1.02.01',
            'penyetor' => 'Anggota',
        ]);
        $this->bindRequest($request);

        $response = app(TransaksiController::class)->angsuran($request);

        $this->assertSame(200, $response->getStatusCode());
        $payload = json_decode($response->getContent(), true);
        $this->assertTrue($payload['success'] ?? false, 'Respons angsuran web harus sukses: '.$response->getContent());
        $this->assertMasihAktif();

        $kodeBaru = DB::table('transaksi_'.self::LOKASI)->whereNotNull('kode')->pluck('kode')->all();
        $this->assertNotEmpty($kodeBaru, 'Transaksi angsuran baru wajib memiliki kode.');
        $this->assertCount(1, array_unique($kodeBaru), 'Baris angsuran dari satu aksi harus memakai satu kode.');
        $this->assertMatchesRegularExpression('/^\d{2}0001$/', $kodeBaru[0], 'Kode angsuran pertama memakai urutan 0001.');
    }

    /** (a) Jalur API: cicilan penutup saldo pokok tetap A, tidak auto-lunas. */
    public function test_angsuran_api_penutup_saldo_pokok_tidak_melunasi_otomatis(): void
    {
        $request = DynamicRequest::create('/api/angsuran/simpan', 'POST', [
            'id' => self::PINJEL_ID,
            'id_kelompok' => 1,
            'jenis_pp' => '1',
            'alokasi' => '1000000',
            'pros_jasa' => '10',
            'tanggal_angsuran' => '2026-02-01',
            'angsuran_pokok' => '100000',
            'angsuran_jasa' => '100000',
            'angsuran_denda' => '0',
            'metode_angsuran' => '1.1.02.01',
            'keterangan_angsuran' => 'Angsuran ke-10',
            'penyetor' => 'Anggota',
        ]);
        $this->bindRequest($request);

        $response = app(ApiAngsuranController::class)->simpan($request);

        $this->assertSame(200, $response->getStatusCode());
        $payload = json_decode($response->getContent(), true);
        $this->assertTrue($payload['success'] ?? false, 'Respons angsuran API harus sukses: '.$response->getContent());
        $this->assertMasihAktif();

        $kodeBaru = DB::table('transaksi_'.self::LOKASI)->whereNotNull('kode')->pluck('kode')->all();
        $this->assertNotEmpty($kodeBaru, 'Transaksi angsuran baru wajib memiliki kode.');
        $this->assertCount(1, array_unique($kodeBaru), 'Baris angsuran dari satu aksi harus memakai satu kode.');
        $this->assertMatchesRegularExpression('/^\d{2}0001$/', $kodeBaru[0], 'Kode angsuran pertama memakai urutan 0001.');
    }

    /** (b) Aksi klik manual Validasi Lunas mengubah status menjadi L + tgl_lunas. */
    public function test_validasi_lunas_manual_mengubah_status_menjadi_l(): void
    {
        DB::table('pinjaman_anggota_'.self::LOKASI)->insert([
            'id' => 1,
            'id_pinkel' => self::PINJEL_ID,
            'alokasi' => 1000000,
            'pros_jasa' => 10,
            'status' => 'A',
            'tgl_lunas' => null,
        ]);

        DB::table('data_pemanfaat')->insert([
            'id' => 1,
            'id_pinkel' => self::PINJEL_ID,
            'lokasi' => self::LOKASI,
            'status' => 'A',
        ]);

        $request = DynamicRequest::create('/perguliran/'.self::PINJEL_ID, 'PUT', ['status' => 'L']);
        $this->bindRequest($request);

        $perguliran = PinjamanKelompok::where('id', self::PINJEL_ID)->firstOrFail();
        $response = app(PinjamanKelompokController::class)->update($request, $perguliran);

        $this->assertSame(202, $response->getStatusCode());
        $today = date('Y-m-d');

        $pinkel = DB::table('pinjaman_kelompok_'.self::LOKASI)->where('id', self::PINJEL_ID)->first();
        $this->assertSame('L', $pinkel->status);
        $this->assertSame($today, $pinkel->tgl_lunas);

        $anggota = DB::table('pinjaman_anggota_'.self::LOKASI)->where('id', 1)->first();
        $this->assertSame('L', $anggota->status);
        $this->assertSame($today, $anggota->tgl_lunas);

        $pemanfaat = DB::table('data_pemanfaat')->where('id', 1)->first();
        $this->assertSame('L', $pemanfaat->status);
    }

    /** (b) HTTP-level: POST /perguliran/{id} dengan _method=PUT & status=L (form Validasi Lunas). */
    public function test_validasi_lunas_manual_via_route_http_mengubah_status_menjadi_l(): void
    {
        $this->siapkanKoneksiTenantUntukHttp();

        DB::table('pinjaman_anggota_'.self::LOKASI)->insert([
            'id' => 1,
            'id_pinkel' => self::PINJEL_ID,
            'alokasi' => 1000000,
            'pros_jasa' => 10,
            'status' => 'A',
            'tgl_lunas' => null,
        ]);

        DB::table('data_pemanfaat')->insert([
            'id' => 1,
            'id_pinkel' => self::PINJEL_ID,
            'lokasi' => self::LOKASI,
            'status' => 'A',
        ]);

        $response = $this->post('/perguliran/'.self::PINJEL_ID, [
            '_method' => 'PUT',
            'status' => 'L',
        ]);

        $this->assertSame(
            202,
            $response->getStatusCode(),
            'Route update harus mengembalikan 202 JSON, body: '.$response->getContent()
        );
        $payload = json_decode($response->getContent(), true);
        $this->assertIsArray($payload, 'Respons harus JSON valid: '.$response->getContent());
        $this->assertStringContainsString('Validasi Pelunasan', $payload['msg'] ?? '');
        $this->assertSame(self::PINJEL_ID, $payload['id'] ?? null);

        $today = date('Y-m-d');
        $pinkel = DB::table('pinjaman_kelompok_'.self::LOKASI)->where('id', self::PINJEL_ID)->first();
        $this->assertSame('L', $pinkel->status);
        $this->assertSame($today, $pinkel->tgl_lunas);

        $anggota = DB::table('pinjaman_anggota_'.self::LOKASI)->where('id', 1)->first();
        $this->assertSame('L', $anggota->status);
        $this->assertSame($today, $anggota->tgl_lunas);

        $pemanfaat = DB::table('data_pemanfaat')->where('id', 1)->first();
        $this->assertSame('L', $pemanfaat->status);
    }

    /** Pinjaman status A dengan saldo pokok 0 tetap tampil di tab Aktif. */
    public function test_tab_aktif_tetap_menampilkan_pinjaman_a_saldo_pokok_nol(): void
    {
        // Realisasi penuh: total realisasi_pokok = alokasi (saldo_pokok 0).
        DB::table('real_angsuran_'.self::LOKASI)->insert([
            'id' => 2,
            'loan_id' => (string) self::PINJEL_ID,
            'tgl_transaksi' => '2026-02-01',
            'realisasi_pokok' => 100000,
            'realisasi_jasa' => 100000,
            'sum_pokok' => 1000000,
            'sum_jasa' => 100000,
            'saldo_pokok' => 0,
            'saldo_jasa' => 0,
            'tunggakan_pokok' => 0,
            'tunggakan_jasa' => 0,
            'lu' => '2026-02-01 00:00:00',
            'id_user' => 1,
        ]);

        $request = DynamicRequest::create('/perguliran/aktif', 'GET', [], [], [], [
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);
        $this->bindRequest($request);

        $response = app(PinjamanKelompokController::class)->aktif();
        $payload = json_decode($response->getContent(), true);
        $ids = array_column($payload['data'] ?? [], 'id');

        $this->assertContains(
            self::PINJEL_ID,
            $ids,
            'Pinjaman A dengan saldo pokok 0 harus tetap tampil di tab Aktif sampai validasi lunas manual.'
        );
    }
}

/**
 * Illuminate\Http\Request tidak selalu memiliki AllowDynamicProperties;
 * TransaksiController::angsuran() mengisi properti request (pokok, jasa, ...).
 */
#[\AllowDynamicProperties]
class DynamicRequest extends Request
{
}
