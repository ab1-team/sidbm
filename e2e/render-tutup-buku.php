<?php
// Local Playwright fixture renderer for the shipped Tutup Buku allocation form.
// Boots the real Laravel app, seeds an isolated in-memory SQLite shard and
// invokes TransaksiController::simpanTutupBuku() so the committed controller,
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
    'tenant.is_kab' => false,
    'database.default' => 'tutup_buku_e2e',
    'database.connections.tutup_buku_e2e' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => false,
    ],
]);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$schema = Schema::connection('tutup_buku_e2e');
$schema->create('users', function (Blueprint $table) {
    $table->increments('id');
    $table->string('name')->nullable();
    $table->string('uname')->nullable();
    $table->integer('lokasi');
});
$schema->create('kecamatan', function (Blueprint $table) {
    $table->increments('id');
    $table->string('kd_kec');
    $table->date('tgl_pakai')->nullable();
});
$schema->create('sebutan_desa', function (Blueprint $table) {
    $table->integer('id');
    $table->string('sebutan_desa');
});
$schema->create('desa', function (Blueprint $table) {
    $table->string('kd_desa');
    $table->string('kode_desa');
    $table->string('kd_kec');
    $table->string('nama_desa');
    $table->integer('sebutan')->nullable();
});
$schema->create('admin_invoice', function (Blueprint $table) {
    $table->increments('idv');
    $table->integer('lokasi');
    $table->string('status');
    $table->integer('jenis_pembayaran')->nullable();
    $table->string('tgl_invoice')->nullable();
});
$schema->create('admin_jenis_pembayaran', function (Blueprint $table) {
    $table->increments('id');
    $table->string('nama_jp')->nullable();
});
$schema->create('whatsapp', function (Blueprint $table) {
    $table->increments('id');
    $table->integer('lokasi')->nullable();
    $table->string('nama')->nullable();
    $table->string('instance_name')->nullable();
    $table->string('status')->nullable();
});
$schema->create('rekening_1', function (Blueprint $table) {
    $table->increments('id');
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
    $table->increments('idt');
    $table->string('kode')->nullable();
    $table->string('tgl_transaksi')->nullable();
    $table->string('rekening_debit');
    $table->string('rekening_kredit');
    $table->string('idtp')->default('0');
    $table->string('id_pinj')->default('0');
    $table->string('id_pinj_i')->default('0');
    $table->string('keterangan_transaksi')->nullable();
    $table->string('relasi')->nullable();
    $table->double('jumlah')->default(0);
    $table->string('urutan')->default('0');
    $table->integer('id_user')->nullable();
    $table->timestamps();
    $table->softDeletes();
});

$rekening = function (string $kode, string $nama, string $lev1 = '2', ?string $nonaktif = null) {
    DB::table('rekening_1')->insert([
        'parent_id' => null,
        'lev1' => $lev1,
        'lev2' => $lev1 === '2' ? '1' : ($lev1 === '3' ? '2' : null),
        'lev3' => $lev1 === '2' ? '4' : ($lev1 === '3' ? '1' : null),
        'lev4' => $lev1 === '2' ? substr($kode, -1) : ($lev1 === '3' ? '1' : null),
        'kode_akun' => $kode,
        'nama_akun' => $nama,
        'jenis_mutasi' => in_array($lev1, ['2', '3', '4']) ? 'kredit' : 'debit',
        'tgl_nonaktif' => $nonaktif,
    ]);
};
$saldo = function (string $id, string $kode, int $tahun, int $bulan, float $debit, float $kredit) {
    DB::table('saldo_1')->insert([
        'id' => $id, 'kode_akun' => $kode, 'tahun' => $tahun,
        'bulan' => $bulan, 'debit' => $debit, 'kredit' => $kredit,
    ]);
};

DB::table('users')->insert(['id' => 1, 'name' => 'Operator Demo', 'uname' => 'demo', 'lokasi' => 1]);
DB::table('kecamatan')->insert(['id' => 1, 'kd_kec' => '33.08.19', 'tgl_pakai' => '2018-01-01']);
DB::table('sebutan_desa')->insert(['id' => 1, 'sebutan_desa' => 'Desa']);
DB::table('desa')->insert([
    ['kd_desa' => '2001', 'kode_desa' => '33.08.19.2001', 'kd_kec' => '33.08.19', 'nama_desa' => 'Tembelanggunung', 'sebutan' => 1],
    ['kd_desa' => '2002', 'kode_desa' => '33.08.19.2002', 'kd_kec' => '33.08.19', 'nama_desa' => 'Pamutuh', 'sebutan' => 1],
]);

$rekening('2.1.04.01', 'Kegiatan sosial kemasyarakatan dan bantuan RTM');
$rekening('2.1.04.02', 'Utang Laba Bagian Desa');
$rekening('2.1.04.03', 'Pelatihan masyarakat dan kelompok pemanfaat umum');
$rekening('2.1.04.05', 'Utang Laba untuk Peningkatan Kapasitas');
$rekening('2.1.04.06', 'Utang Laba untuk Dana Sosial');
$rekening('3.2.01.01', 'Laba Ditahan', '3');
$rekening('4.1.01.01', 'Pendapatan Jasa', '4');
$rekening('5.1.01.01', 'Biaya Operasional', '5');

$saldo('410101202500', '4.1.01.01', 2025, 0, 0, 3500);
foreach ([1 => 111, 2 => 222, 3 => 333, 4 => 1000, 5 => 150, 6 => 50] as $urut => $nilai) {
    $saldo('3308192025'.str_pad((string) $urut, 3, '0', STR_PAD_LEFT), '33.08.19', 2025, 0, 0, $nilai);
}

$session = $app['session.store'];
$session->start();
$session->put([
    'lokasi' => 1,
    'lokasi_user' => 1,
    'nama' => 'Operator Demo',
    'nama_lembaga' => 'BUMDesma Demo',
    'menu' => [],
    'akses_menu' => [],
    'tombol' => [],
    'config' => json_encode([
        'sidebarColor' => 'primary',
        'sidebarType' => 'bg-white',
        'darkMode' => '',
        'sidebarMini' => '',
        'navbarFixed' => '',
    ]),
]);

$request = Request::create('/transaksi/tutup_buku', 'POST', [
    'tahun' => 2025,
    'tgl_pakai' => '2018-01-01',
    'pembagian_laba' => 'true',
]);
$request->setLaravelSession($session);
$app->instance('request', $request);

$controller = $app->make(App\Http\Controllers\TransaksiController::class);
$view = $controller->simpanTutupBuku($request);
$html = $view->render();

while (ob_get_level() > 0) {
    ob_end_clean();
}

echo $html;
