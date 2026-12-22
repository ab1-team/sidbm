<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Anggota;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Tes regresi fitur activity_logs (SQLite file temp, bukan DB produksi).
 *
 * Membuktikan:
 *  - create/update/delete (Eloquent, mass update/insert, upsert, raw DB) tercatat;
 *  - isi log: siapa (aktor + guard), apa (aksi/tabel/entitas/record_id/data),
 *    kapan (created_at), dimana (kecamatan_id/wilayah/IP/route/url);
 *  - jalur HTTP web (PUT) dan API Sanctum (PUT /api/v1/pengaturan/update-alamat);
 *  - kegagalan menulis log tidak memutus operasi utama;
 *  - activity_logs & tabel infra tidak melog dirinya sendiri;
 *  - redaksi nilai sensitif (pass/password/token/remember);
 *  - file DDL production idempoten dan lengkap.
 */
class ActivityLogTest extends TestCase
{
    private const LOKASI = 301;

    private string $dbFile;

    protected function setUp(): void
    {
        // PHP 8.4 memicu E_DEPRECATED implicit-nullable dari kelas vendor lama
        // (Laravel/Sanctum/Symfony) saat autoload; abaikan hanya deprecation dari
        // folder vendor agar tidak menandai test ini deprecated. Deprecation kode
        // aplikasi tetap diteruskan ke error handler PHPUnit.
        set_error_handler(function (int $errno, string $errstr, string $errfile = '') {
            if ($errno === E_DEPRECATED && str_contains($errfile, DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR)) {
                return true;
            }

            return false;
        });

        parent::setUp();

        $tmp = tempnam(sys_get_temp_dir(), 'actlog_');
        $this->assertNotFalse($tmp, 'Gagal membuat file SQLite sementara.');
        $this->dbFile = $tmp;

        foreach (['mysql', 'mysql_b'] as $connection) {
            config([
                "database.connections.{$connection}.driver" => 'sqlite',
                "database.connections.{$connection}.database" => $this->dbFile,
                "database.connections.{$connection}.prefix" => '',
            ]);
            DB::purge($connection);
        }

        config([
            'database.default' => 'mysql',
            'tenant.suffix' => '_'.self::LOKASI,
            'tenant.is_kab' => false,
        ]);

        $this->createSchema();
        $this->seedBaseData();

        Session::put('lokasi', self::LOKASI);
        Session::put('nama_lembaga', 'Koperasi Uji 301');
    }

    protected function tearDown(): void
    {
        foreach (['mysql', 'mysql_b', 'mysql__activitylog', 'mysql_b__activitylog'] as $connection) {
            DB::purge($connection);
        }

        if (isset($this->dbFile) && file_exists($this->dbFile)) {
            @unlink($this->dbFile);
        }

        restore_error_handler();

        parent::tearDown();
    }

    // ---------------------------------------------------------------------
    // HARNESS
    // ---------------------------------------------------------------------

    private function createSchema(): void
    {
        $db = DB::connection('mysql');

        $db->statement('CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY,
            uname TEXT NULL,
            namadepan TEXT NULL,
            namabelakang TEXT NULL,
            nama TEXT NULL,
            nik TEXT NULL,
            lokasi INTEGER NULL,
            alamat TEXT NULL,
            pass TEXT NULL,
            remember_token TEXT NULL,
            name TEXT NULL,
            email TEXT NULL
        )');

        $db->statement('CREATE TABLE IF NOT EXISTS anggota_301 (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nik TEXT NULL,
            namadepan TEXT NULL,
            namabelakang TEXT NULL,
            jk TEXT NULL,
            tempat_lahir TEXT NULL,
            tgl_lahir TEXT NULL,
            alamat TEXT NULL,
            desa TEXT NULL,
            lokasi INTEGER NULL,
            hp TEXT NULL,
            kk TEXT NULL,
            nik_penjamin TEXT NULL,
            penjamin TEXT NULL,
            hubungan TEXT NULL,
            usaha TEXT NULL,
            foto TEXT NULL,
            terdaftar TEXT NULL,
            status TEXT NULL,
            petugas INTEGER NULL
        )');

        $db->statement('CREATE TABLE IF NOT EXISTS rekening_301 (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kode_akun TEXT NULL,
            nama_akun TEXT NULL
        )');

        // Struktur minimal untuk middleware IdentifyTenant / TenantResolver.
        $db->statement('CREATE TABLE IF NOT EXISTS kecamatan (
            id INTEGER PRIMARY KEY,
            kd_kec TEXT NULL,
            kd_kab TEXT NULL,
            web_kec TEXT NULL,
            web_alternatif TEXT NULL,
            nama_lembaga_sort TEXT NULL,
            ttd_tagihan TEXT NULL
        )');

        $db->statement('CREATE TABLE IF NOT EXISTS kabupaten (
            id INTEGER PRIMARY KEY,
            kd_kab TEXT NULL,
            nama_kab TEXT NULL,
            web_kab TEXT NULL,
            web_kab_alternatif TEXT NULL
        )');

        $db->statement('CREATE TABLE IF NOT EXISTS admin_invoice (
            id INTEGER PRIMARY KEY,
            lokasi INTEGER NULL,
            status TEXT NULL,
            tgl_invoice TEXT NULL,
            tgl_lunas TEXT NULL
        )');

        $db->statement('CREATE TABLE IF NOT EXISTS sessions (
            id TEXT PRIMARY KEY,
            user_id INTEGER NULL,
            ip_address TEXT NULL,
            user_agent TEXT NULL,
            payload TEXT NULL,
            last_activity INTEGER NULL
        )');
    }

    /**
     * Seed data dasar SEBELUM activity_logs dibuat supaya tidak menghasilkan log.
     */
    private function seedBaseData(): void
    {
        $db = DB::connection('mysql');

        $db->table('users')->insert([
            'id' => 11,
            'uname' => 'budi',
            'namadepan' => 'Budi',
            'namabelakang' => 'Santoso',
            'nama' => 'Budi Santoso',
            'lokasi' => self::LOKASI,
            'alamat' => null,
            'pass' => 'secretlama',
        ]);

        $db->table('rekening_301')->insert([
            'id' => 1,
            'kode_akun' => '1.1.01',
            'nama_akun' => 'Kas',
        ]);

        // DDL activity_logs (setara file production, versi SQLite).
        $db->statement('CREATE TABLE IF NOT EXISTS activity_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kecamatan_id INTEGER NULL,
            wilayah_nama TEXT NULL,
            aktor_id INTEGER NULL,
            aktor_nama TEXT NULL,
            aktor_username TEXT NULL,
            aktor_guard TEXT NULL,
            aksi TEXT NOT NULL,
            metode TEXT NULL,
            tabel TEXT NOT NULL,
            entitas TEXT NULL,
            record_id TEXT NULL,
            data_lama TEXT NULL,
            data_baru TEXT NULL,
            kondisi TEXT NULL,
            ip_address TEXT NULL,
            user_agent TEXT NULL,
            method TEXT NULL,
            route TEXT NULL,
            url TEXT NULL,
            koneksi TEXT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');
    }

    private function makeUser(array $overrides = []): User
    {
        return User::factory()->make(array_merge([
            'id' => 11,
            'uname' => 'budi',
            'namadepan' => 'Budi',
            'namabelakang' => 'Santoso',
            'nama' => 'Budi Santoso',
            'lokasi' => self::LOKASI,
        ], $overrides));
    }

    private function actingAsWeb(User $user): void
    {
        $this->actingAs($user, 'web');
        Session::put('lokasi', self::LOKASI);
    }

    private function logRows()
    {
        return DB::table('activity_logs')->orderBy('id')->get();
    }

    private function decode($json): ?array
    {
        if ($json === null || $json === '') {
            return null;
        }

        return json_decode($json, true);
    }

    // ---------------------------------------------------------------------
    // TES
    // ---------------------------------------------------------------------

    public function test_create_id_tetap_milik_model_meski_urutan_activity_logs_berbeda(): void
    {
        DB::table('activity_logs')->insert([
            'id' => 500,
            'aksi' => 'insert',
            'tabel' => 'fixture',
        ]);

        $previousLogPdo = null;
        foreach ([false, true] as $reconnect) {
            if ($reconnect) {
                DB::purge('mysql');
            }

            $anggota = Anggota::create(['nik' => $reconnect ? 'kedua' : 'pertama']);
            $actualId = DB::table('anggota_301')->where('nik', $anggota->nik)->value('id');

            $this->assertSame((int) $actualId, (int) $anggota->id);
            $this->assertSame((string) $actualId, DB::table('activity_logs')
                ->where('tabel', 'anggota_301')->orderByDesc('id')->value('record_id'));
            $logPdo = DB::connection('mysql__activitylog')->getPdo();
            $this->assertNotSame(DB::connection('mysql')->getPdo(), $logPdo);
            if ($reconnect) {
                $this->assertNotSame($previousLogPdo, $logPdo);
            }
            $previousLogPdo = $logPdo;
        }
    }

    public function test_eloquent_create_update_delete_anggota_tercatat_lengkap(): void
    {
        $this->actingAsWeb($this->makeUser());

        $anggota = Anggota::create([
            'nik' => '3301010101010001',
            'namadepan' => 'Siti',
            'namabelakang' => 'Aminah',
            'jk' => 'P',
            'status' => '1',
        ]);
        $this->assertNotNull($anggota->id);
        $targetId = $anggota->id;

        $model = Anggota::find($targetId);
        $model->update(['namadepan' => 'Siti Baru']);
        $model->delete();

        $rows = $this->logRows();
        $this->assertCount(3, $rows);

        $insert = $rows[0];
        $this->assertSame('insert', $insert->aksi);
        $this->assertSame('insert', $insert->metode);
        $this->assertSame('anggota_301', $insert->tabel);
        $this->assertSame('anggota', $insert->entitas);
        $this->assertSame((string) $targetId, (string) $insert->record_id);
        $this->assertSame(11, (int) $insert->aktor_id);
        $this->assertSame('Budi Santoso', $insert->aktor_nama);
        $this->assertSame('budi', $insert->aktor_username);
        $this->assertSame('web', $insert->aktor_guard);
        $this->assertSame(self::LOKASI, (int) $insert->kecamatan_id);
        $this->assertSame('Koperasi Uji 301', $insert->wilayah_nama);
        $this->assertSame('mysql', $insert->koneksi);
        $this->assertNotEmpty($insert->created_at);

        $dataBaruInsert = $this->decode($insert->data_baru);
        $this->assertIsArray($dataBaruInsert);
        $this->assertSame('Siti', $dataBaruInsert['namadepan']);
        $this->assertSame('3301010101010001', $dataBaruInsert['nik']);

        $update = $rows[1];
        $this->assertSame('update', $update->aksi);
        $this->assertSame('update', $update->metode);
        $this->assertSame('anggota_301', $update->tabel);
        $this->assertSame((string) $targetId, (string) $update->record_id);
        $this->assertSame(self::LOKASI, (int) $update->kecamatan_id);
        $this->assertSame(11, (int) $update->aktor_id);
        $this->assertNotEmpty($update->created_at);

        $dataBaruUpdate = $this->decode($update->data_baru);
        $this->assertSame('Siti Baru', $dataBaruUpdate['namadepan']);

        $kondisiUpdate = $this->decode($update->kondisi);
        $this->assertIsArray($kondisiUpdate);
        $this->assertStringContainsString('id', $kondisiUpdate['where']);
        $this->assertSame([$targetId], array_map('intval', $kondisiUpdate['bindings']));

        $delete = $rows[2];
        $this->assertSame('delete', $delete->aksi);
        $this->assertSame('delete', $delete->metode);
        $this->assertSame('anggota_301', $delete->tabel);
        $this->assertSame((string) $targetId, (string) $delete->record_id);
        $this->assertNull($this->decode($delete->data_baru));
        $this->assertSame(self::LOKASI, (int) $delete->kecamatan_id);
        $this->assertNotEmpty($delete->created_at);
    }

    public function test_mass_insert_mass_update_raw_db_dan_upsert_tercatat(): void
    {
        $this->actingAsWeb($this->makeUser());

        // Mass insert via query builder.
        DB::table('anggota_301')->insert([
            'id' => 50,
            'nik' => '3301010101010050',
            'namadepan' => 'Insert Builder',
            'namabelakang' => 'Satu',
            'status' => '1',
        ]);

        // Mass update via Eloquent builder.
        Anggota::where('id', 50)->update(['status' => '0']);

        // Mass update via query builder.
        DB::table('anggota_301')->where('id', 50)->update(['namadepan' => 'Massal']);

        // Raw DB::update dengan binding.
        DB::update("update anggota_301 set status = '1' where id = ?", [50]);

        // Raw DB::update dengan binding string.
        DB::update('update anggota_301 set namadepan = ? where id = ?', ['Raw Binding', 50]);

        // Raw DB::statement tanpa binding (literal SQL).
        DB::statement("UPDATE anggota_301 SET status = '2' WHERE id = 50");

        // Raw DB::statement DELETE.
        DB::statement('DELETE FROM anggota_301 WHERE id = 50');

        // Upsert (SQLite: insert ... on conflict do update; MySQL: on duplicate key update).
        DB::table('anggota_301')->upsert([
            ['id' => 51, 'nik' => '3301010101010051', 'namadepan' => 'Upsert', 'status' => '1'],
        ], ['id'], ['namadepan']);

        $rows = $this->logRows();
        $this->assertCount(8, $rows);

        $this->assertSame(
            ['insert', 'update', 'update', 'update', 'update', 'update', 'delete', 'insert'],
            $rows->pluck('aksi')->all()
        );
        $this->assertSame(
            ['anggota_301', 'anggota_301', 'anggota_301', 'anggota_301', 'anggota_301', 'anggota_301', 'anggota_301', 'anggota_301'],
            $rows->pluck('tabel')->all()
        );
        $this->assertSame(
            ['50', '50', '50', '50', '50', '50', '50', '51'],
            $rows->pluck('record_id')->map(fn ($v) => (string) $v)->all()
        );

        $this->assertSame('Insert Builder', $this->decode($rows[0]->data_baru)['namadepan']);
        $this->assertSame('0', (string) $this->decode($rows[1]->data_baru)['status']);
        $this->assertSame('Massal', $this->decode($rows[2]->data_baru)['namadepan']);
        $this->assertSame('1', (string) $this->decode($rows[3]->data_baru)['status']);
        $this->assertSame('Raw Binding', $this->decode($rows[4]->data_baru)['namadepan']);
        $this->assertSame('2', (string) $this->decode($rows[5]->data_baru)['status']);

        $kondisiRaw = $this->decode($rows[5]->kondisi);
        $this->assertStringContainsString('id = 50', $kondisiRaw['where']);

        // Baris upsert terdeteksi sebagai metode upsert dengan aksi insert.
        $this->assertSame('upsert', $rows[7]->metode);
        $this->assertSame('insert', $rows[7]->aksi);
        $this->assertSame('51', (string) $rows[7]->record_id);
    }

    public function test_nilai_sensitif_diredaksi(): void
    {
        $this->actingAsWeb($this->makeUser());

        DB::table('users')->where('id', 11)->update([
            'pass' => 'rahasia-sekali',
            'remember_token' => 'token-abc-123',
            'namadepan' => 'Budi',
        ]);

        $row = $this->logRows()->last();
        $this->assertSame('users', $row->tabel);
        $this->assertSame('11', (string) $row->record_id);

        $data = $this->decode($row->data_baru);
        $this->assertSame('[REDACTED]', $data['pass']);
        $this->assertSame('[REDACTED]', $data['remember_token']);
        $this->assertStringNotContainsString('rahasia-sekali', (string) $row->data_baru);
        $this->assertStringNotContainsString('token-abc-123', (string) $row->data_baru);
    }

    public function test_http_put_route_mencatat_metode_route_dan_ip(): void
    {
        $this->actingAsWeb($this->makeUser());

        $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->withHeader('User-Agent', 'ActivityLogTest/1.0')
            ->put('/pengaturan/coa/1.1.01', [
                'id_akun' => '1.1.01',
                'nama_akun' => '1.1.01. Kas Baru',
            ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);

        $row = $this->logRows()->last();
        $this->assertSame('update', $row->aksi);
        $this->assertSame('rekening_301', $row->tabel);
        $this->assertSame('rekening', $row->entitas);
        $this->assertSame('PUT', $row->method);
        $this->assertSame('pengaturan/coa/1.1.01', $row->route);
        $this->assertSame('203.0.113.9', $row->ip_address);
        $this->assertStringContainsString('ActivityLogTest', (string) $row->user_agent);
        $this->assertStringContainsString('/pengaturan/coa/1.1.01', (string) $row->url);
        $this->assertSame('web', $row->aktor_guard);
        $this->assertSame(11, (int) $row->aktor_id);
        $this->assertSame(self::LOKASI, (int) $row->kecamatan_id);
        $this->assertNotEmpty($row->created_at);
        $this->assertSame('Kas Baru', $this->decode($row->data_baru)['nama_akun']);
    }

    public function test_api_sanctum_update_alamat_tercatat(): void
    {
        Sanctum::actingAs($this->makeUser());

        $response = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.5'])
            ->withHeader('User-Agent', 'SidbmMobile/2.0')
            ->json('PUT', '/api/v1/pengaturan/update-alamat', [
                'alamat' => 'Jl. Melati No. 7',
            ]);

        $response->assertOk();
        $response->assertJson([
            'status' => true,
            'message' => 'Alamat berhasil diubah',
        ]);

        $row = $this->logRows()->last();
        $this->assertSame('update', $row->aksi);
        $this->assertSame('users', $row->tabel);
        $this->assertSame('11', (string) $row->record_id);
        $this->assertSame('sanctum', $row->aktor_guard);
        $this->assertSame(11, (int) $row->aktor_id);
        $this->assertSame('Budi Santoso', $row->aktor_nama);
        $this->assertSame('budi', $row->aktor_username);
        $this->assertSame(self::LOKASI, (int) $row->kecamatan_id);
        $this->assertSame('PUT', $row->method);
        $this->assertSame('api/v1/pengaturan/update-alamat', $row->route);
        $this->assertSame('198.51.100.5', $row->ip_address);
        $this->assertStringContainsString('SidbmMobile/2.0', (string) $row->user_agent);
        $this->assertStringContainsString('/api/v1/pengaturan/update-alamat', (string) $row->url);
        $this->assertNotEmpty($row->created_at);
        $this->assertSame('Jl. Melati No. 7', $this->decode($row->data_baru)['alamat']);
    }

    public function test_gagal_menulis_activity_logs_tidak_memutus_operasi_utama(): void
    {
        $this->actingAsWeb($this->makeUser());

        DB::statement('DROP TABLE activity_logs');

        $anggota = Anggota::create([
            'nik' => '3301010101010002',
            'namadepan' => 'Tetap',
            'namabelakang' => 'Jalan',
            'status' => '1',
        ]);

        $this->assertNotNull($anggota->id);
        $this->assertSame(1, DB::table('anggota_301')->where('id', $anggota->id)->count());

        DB::update('update anggota_301 set namadepan = ? where id = ?', ['Tetap Jalan', $anggota->id]);
        $this->assertSame('Tetap Jalan', DB::table('anggota_301')->where('id', $anggota->id)->value('namadepan'));

        DB::table('anggota_301')->where('id', $anggota->id)->delete();
        $this->assertSame(0, DB::table('anggota_301')->where('id', $anggota->id)->count());
    }

    public function test_activity_logs_dan_tabel_infra_tidak_melog_dirinya_sendiri(): void
    {
        $this->actingAsWeb($this->makeUser());

        Anggota::create([
            'nik' => '3301010101010003',
            'namadepan' => 'Satu',
            'status' => '1',
        ]);

        DB::table('sessions')->insert([
            'id' => 'sess-1',
            'user_id' => 11,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => 'x',
            'last_activity' => 1,
        ]);

        $rows = $this->logRows();
        $this->assertCount(1, $rows);
        $this->assertSame('anggota_301', $rows[0]->tabel);
        $this->assertSame(0, DB::table('activity_logs')->where('tabel', 'activity_logs')->count());
        $this->assertSame(0, DB::table('activity_logs')->where('tabel', 'sessions')->count());
    }

    public function test_tanpa_aktor_dicatat_sebagai_guest_dengan_kecamatan_tenant(): void
    {
        // Tidak ada actingAs: request guest (unit test) menulis langsung.
        DB::table('anggota_301')->insert([
            'nik' => '3301010101010004',
            'namadepan' => 'Guest',
            'status' => '1',
        ]);

        $row = $this->logRows()->last();
        $this->assertSame('insert', $row->aksi);
        $this->assertSame('guest', $row->aktor_guard);
        $this->assertNull($row->aktor_id);
        $this->assertSame(self::LOKASI, (int) $row->kecamatan_id);
        $this->assertNotEmpty($row->created_at);
    }

    public function test_model_activity_log_tidak_memakai_tenancy_suffix(): void
    {
        config(['tenant.suffix' => '_999']);

        $this->assertSame('activity_logs', (new ActivityLog)->getTable());
        $this->assertFalse((new ActivityLog)->timestamps);
    }

    public function test_file_ddl_activity_logs_idempoten_dan_lengkap(): void
    {
        $path = base_path('database/sql/2026_12_21_create_activity_logs.sql');
        $this->assertFileExists($path);
        $sql = file_get_contents($path);

        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS `activity_logs`', $sql);

        $columns = [
            'id', 'kecamatan_id', 'wilayah_nama', 'aktor_id', 'aktor_nama', 'aktor_username',
            'aktor_guard', 'aksi', 'metode', 'tabel', 'entitas', 'record_id', 'data_lama',
            'data_baru', 'kondisi', 'ip_address', 'user_agent', 'method', 'route', 'url',
            'koneksi', 'created_at',
        ];

        foreach ($columns as $column) {
            $this->assertStringContainsString('`'.$column.'`', $sql, "Kolom {$column} hilang dari DDL.");
        }

        $this->assertStringContainsString('PRIMARY KEY (`id`)', $sql);
        $this->assertStringContainsString('KEY `idx_activity_logs_kecamatan_created`', $sql);
        $this->assertStringContainsString('KEY `idx_activity_logs_tabel_record`', $sql);
        $this->assertStringContainsString('KEY `idx_activity_logs_aktor_created`', $sql);
    }
}
