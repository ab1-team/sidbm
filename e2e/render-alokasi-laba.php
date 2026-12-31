<?php
// Local Playwright fixture renderer for the shipped Laporan Alokasi Laba.
// Boots the real Laravel app, seeds an isolated in-memory SQLite shard and
// invokes PelaporanController::alokasi_laba() so the committed controller,
// model queries and Blade view are what the browser receives.

ob_start();
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
ini_set('display_errors', '0');

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
ini_set('display_errors', '0');

config([
    'tenant.suffix' => '_1',
    'database.default' => 'alokasi_e2e',
    'database.connections.alokasi_e2e' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ],
]);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$schema = Schema::connection('alokasi_e2e');

$schema->create('rekening_1', function (Blueprint $table) {
    $table->string('parent_id')->nullable();
    $table->string('lev1');
    $table->string('lev2')->nullable();
    $table->string('lev3')->nullable();
    $table->string('lev4')->nullable();
    $table->string('kode_akun');
    $table->string('nama_akun');
    $table->string('jenis_mutasi')->nullable();
    $table->string('tgl_nonaktif')->nullable();
});

$schema->create('saldo_1', function (Blueprint $table) {
    $table->string('id')->primary();
    $table->string('kode_akun');
    $table->integer('tahun');
    $table->integer('bulan');
    $table->double('debit')->default(0);
    $table->double('kredit')->default(0);
});

$schema->create('transaksi_1', function (Blueprint $table) {
    $table->string('idt')->primary();
    $table->string('rekening_debit');
    $table->string('rekening_kredit');
    $table->string('tgl_transaksi')->nullable();
    $table->string('keterangan_transaksi')->nullable();
    $table->double('jumlah')->default(0);
    $table->string('deleted_at')->nullable();
});

$schema->create('desa', function (Blueprint $table) {
    $table->string('kd_desa');
    $table->string('kode_desa');
    $table->string('kd_kec');
    $table->string('nama_desa');
    $table->integer('sebutan')->nullable();
});

$schema->create('sebutan_desa', function (Blueprint $table) {
    $table->integer('id');
    $table->string('sebutan_desa');
});

$migration = require __DIR__.'/../database/migrations/2026_12_30_000000_create_alokasi_laba_desa_table.php';
$migration->up();

$rekening = function (string $kode, string $nama, string $lev1 = '2', ?string $nonaktif = null) {
    DB::table('rekening_1')->insert([
        'parent_id' => null,
        'lev1' => $lev1,
        'lev2' => $lev1 === '2' ? '1' : null,
        'lev3' => $lev1 === '2' ? (str_starts_with($kode, '2.1.05') ? '5' : '4') : null,
        'lev4' => $lev1 === '2' ? substr($kode, -1) : null,
        'kode_akun' => $kode,
        'nama_akun' => $nama,
        'jenis_mutasi' => $lev1 === '2' ? 'kredit' : 'debit',
        'tgl_nonaktif' => $nonaktif,
    ]);
};

$saldo = function (string $id, string $kode, int $tahun, int $bulan, float $debit, float $kredit) {
    DB::table('saldo_1')->insert([
        'id' => $id,
        'kode_akun' => $kode,
        'tahun' => $tahun,
        'bulan' => $bulan,
        'debit' => $debit,
        'kredit' => $kredit,
    ]);
};

// Laba/Rugi tahun 2025 (tampil pada laporan alokasi tahun 2026): 4.500 - 1.000 = 3.500.
$rekening('4.1.01.01', 'Pendapatan Jasa', '4');
$saldo('410101202500', '4.1.01.01', 2025, 0, 0, 4500);
$rekening('5.1.01.01', 'Biaya Operasional', '5');
$saldo('510101202500', '5.1.01.01', 2025, 0, 1000, 0);

// Akun COA 2.1.04.xx (sama dengan form input): nama dari rekening, nominal dari saldo kode akun.
$rekening('2.1.04.01', 'Kegiatan sosial kemasyarakatan dan bantu RTM');
$rekening('2.1.04.02', 'Utang Laba Bagian Desa');
$rekening('2.1.04.03', 'Pelatihan masyarakat dan kelompok pemanfaat umum');
$rekening('2.1.04.05', 'Utang Laba untuk Peningkatan Kapasitas');
$rekening('2.1.04.06', 'Utang Laba untuk Dana Sosial');
$saldo('210401202600', '2.1.04.01', 2026, 0, 0, 150);
$saldo('210402202600', '2.1.04.02', 2026, 0, 0, 250);
$saldo('210403202600', '2.1.04.03', 2026, 0, 0, 300);
$saldo('210405202600', '2.1.04.05', 2026, 0, 0, 250);
$saldo('210406202600', '2.1.04.06', 2026, 0, 0, 150);

// Distractor 2.1.05.xx (Utang Jangka Pendek Lainnya): tidak pernah diinput di alokasi laba.
$rekening('2.1.05.01', 'Utang Jangka Pendek Lainnya');
$saldo('210501202600', '2.1.05.01', 2026, 0, 0, 777);

// Saldo lama per kecamatan (posisi 1-6). Posisi 1-3 tidak boleh tampil hardcoded;
// posisi 4-6 tetap menjadi bagian LABA DITAHAN.
foreach ([1 => 111, 2 => 222, 3 => 333, 4 => 2200, 5 => 150, 6 => 50] as $urut => $nilai) {
    $saldo('330819202600'.$urut, '33.08.19', 2026, 0, 0, $nilai);
}

DB::table('sebutan_desa')->insert(['id' => 1, 'sebutan_desa' => 'Desa']);
DB::table('desa')->insert([
    ['kd_desa' => '2001', 'kode_desa' => '33.08.19.2001', 'kd_kec' => '33.08.19', 'nama_desa' => 'Tembelanggunung', 'sebutan' => 1],
    ['kd_desa' => '2002', 'kode_desa' => '33.08.19.2002', 'kd_kec' => '33.08.19', 'nama_desa' => 'Pamutuh', 'sebutan' => 1],
]);
$saldo('330819200120260', '33.08.19.2001', 2026, 0, 0, 9999);
$now = date('Y-m-d H:i:s');
DB::table('alokasi_laba_desa')->insert([
    ['kd_kec' => '33.08.19', 'kd_desa' => '2001', 'kode_akun' => '2.1.04.02', 'tahun' => 2026, 'nominal' => 100, 'created_at' => $now, 'updated_at' => $now],
    ['kd_kec' => '33.08.19', 'kd_desa' => '2002', 'kode_akun' => '2.1.04.02', 'tahun' => 2026, 'nominal' => 150, 'created_at' => $now, 'updated_at' => $now],
]);

$controller = new App\Http\Controllers\PelaporanController();
$method = (new ReflectionClass($controller))->getMethod('alokasi_laba');
$method->setAccessible(true);

$html = $method->invoke($controller, [
    'tahun' => 2026,
    'tgl_kondisi' => '2026-01-01',
    'type' => 'html',
    'kec' => (object) ['id' => '1', 'kd_kec' => '33.08.19'],
    'tanda_tangan' => '',
    'logo' => '',
    'nama_lembaga' => 'BUMDesma Demo',
    'nama_kecamatan' => 'Kecamatan Demo',
    'nomor_usaha' => 'SK Demo',
    'info' => 'Alamat Demo',
]);

// Buang noise deprecation PHP/Laravel dari buffer agar respons hanya berisi HTML laporan.
while (ob_get_level() > 0) {
    ob_end_clean();
}

echo $html;
