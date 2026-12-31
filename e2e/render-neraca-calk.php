<?php
// Local Playwright fixture renderer for the shipped Neraca and CALK reports
// after tutup buku + alokasi laba (2.1.04.* + breakdown desa).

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
    'database.default' => 'neraca_calk_e2e',
    'database.connections.neraca_calk_e2e' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => false,
    ],
]);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$schema = Schema::connection('neraca_calk_e2e');

$schema->create('users', function (Blueprint $table) {
    $table->increments('id');
    $table->string('name')->nullable();
    $table->integer('lokasi')->nullable();
    $table->string('level')->nullable();
    $table->string('jabatan')->nullable();
    $table->string('status')->nullable();
    $table->string('sejak')->nullable();
    $table->string('hingga')->nullable();
});
$schema->create('calk', function (Blueprint $table) {
    $table->increments('id');
    $table->string('lokasi')->nullable();
    $table->string('tanggal')->nullable();
    $table->text('catatan')->nullable();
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
$schema->create('akun_level_1', function (Blueprint $table) {
    $table->increments('id');
    $table->string('kode_akun');
    $table->string('nama_akun');
    $table->string('lev1');
});
$schema->create('akun_level_2', function (Blueprint $table) {
    $table->increments('id');
    $table->integer('parent_id');
    $table->string('kode_akun');
    $table->string('nama_akun');
});
$schema->create('akun_level_3', function (Blueprint $table) {
    $table->increments('id');
    $table->integer('parent_id');
    $table->string('kode_akun');
    $table->string('nama_akun');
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
$migration = require __DIR__.'/../database/migrations/2026_12_30_000000_create_alokasi_laba_desa_table.php';
$migration->up();

$rekening = function (string $kode, string $nama, string $lev1, string $lev2, string $lev3, string $lev4, string $parentId) {
    DB::table('rekening_1')->insert([
        'parent_id' => $parentId,
        'lev1' => $lev1,
        'lev2' => $lev2,
        'lev3' => $lev3,
        'lev4' => $lev4,
        'kode_akun' => $kode,
        'nama_akun' => $nama,
        'jenis_mutasi' => in_array($lev1, ['2', '3', '4']) ? 'kredit' : 'debit',
        'tgl_nonaktif' => null,
    ]);
};
$saldo = function (string $id, string $kode, int $tahun, int $bulan, float $debit, float $kredit) {
    DB::table('saldo_1')->insert([
        'id' => $id, 'kode_akun' => $kode, 'tahun' => $tahun,
        'bulan' => $bulan, 'debit' => $debit, 'kredit' => $kredit,
    ]);
};

DB::table('users')->insert([
    'id' => 1, 'name' => 'Operator Demo', 'lokasi' => 1,
    'level' => '1', 'jabatan' => '1', 'status' => '1', 'sejak' => '2018-01-01',
]);
DB::table('sebutan_desa')->insert(['id' => 1, 'sebutan_desa' => 'Desa']);
DB::table('desa')->insert([
    ['kd_desa' => '2001', 'kode_desa' => '33.08.19.2001', 'kd_kec' => '33.08.19', 'nama_desa' => 'Tembelanggunung', 'sebutan' => 1],
    ['kd_desa' => '2002', 'kode_desa' => '33.08.19.2002', 'kd_kec' => '33.08.19', 'nama_desa' => 'Pamutuh', 'sebutan' => 1],
]);

DB::table('akun_level_1')->insert([
    ['id' => 1, 'kode_akun' => '1', 'nama_akun' => 'Aset', 'lev1' => '1'],
    ['id' => 2, 'kode_akun' => '2', 'nama_akun' => 'Kewajiban', 'lev1' => '2'],
    ['id' => 3, 'kode_akun' => '3', 'nama_akun' => 'Ekuitas', 'lev1' => '3'],
]);
DB::table('akun_level_2')->insert([
    ['id' => 11, 'parent_id' => 1, 'kode_akun' => '1.1', 'nama_akun' => 'Aset Lancar'],
    ['id' => 21, 'parent_id' => 2, 'kode_akun' => '2.1', 'nama_akun' => 'Kewajiban Jangka Pendek'],
    ['id' => 31, 'parent_id' => 3, 'kode_akun' => '3.2', 'nama_akun' => 'Ekuitas Lainnya'],
]);
DB::table('akun_level_3')->insert([
    ['id' => 111, 'parent_id' => 11, 'kode_akun' => '1.1.01', 'nama_akun' => 'Kas'],
    ['id' => 211, 'parent_id' => 21, 'kode_akun' => '2.1.04', 'nama_akun' => 'Utang Laba'],
    ['id' => 311, 'parent_id' => 31, 'kode_akun' => '3.2.01', 'nama_akun' => 'Laba Ditahan'],
    ['id' => 312, 'parent_id' => 31, 'kode_akun' => '3.2.02', 'nama_akun' => 'Laba Rugi Tahun Berjalan'],
]);

$rekening('1.1.01.01', 'Kas Tunai', '1', '1', '1', '1', '111');
$rekening('2.1.04.01', 'Kegiatan sosial kemasyarakatan dan bantuan RTM', '2', '1', '4', '1', '211');
$rekening('2.1.04.02', 'Utang Laba Bagian Desa', '2', '1', '4', '2', '211');
$rekening('2.1.04.03', 'Pelatihan masyarakat dan kelompok pemanfaat umum', '2', '1', '4', '3', '211');
$rekening('2.1.04.05', 'Utang Laba untuk Peningkatan Kapasitas', '2', '1', '4', '5', '211');
$rekening('2.1.04.06', 'Utang Laba untuk Dana Sosial', '2', '1', '4', '6', '211');
$rekening('2.1.04.07', 'Utang Laba untuk Cadangan Khusus', '2', '1', '4', '7', '211');
$rekening('3.2.01.01', 'Laba Ditahan', '3', '2', '1', '1', '311');
$rekening('3.2.02.01', 'Laba/Rugi Tahun Berjalan', '3', '2', '2', '1', '312');
$rekening('4.1.01.01', 'Pendapatan Jasa', '4', '1', '1', '1', '0');
$rekening('5.1.01.01', 'Biaya Operasional', '5', '1', '1', '1', '0');

// Saldo 2026 setelah tutup buku 2025 + alokasi laba 2025 (input: 150/500/300/250/150/0 + laba ditahan 2.150).
$saldo('110101202600', '1.1.01.01', 2026, 0, 3500, 0);
$saldo('210401202600', '2.1.04.01', 2026, 0, 0, 150);
$saldo('210402202600', '2.1.04.02', 2026, 0, 0, 500);
$saldo('210403202600', '2.1.04.03', 2026, 0, 0, 300);
$saldo('210405202600', '2.1.04.05', 2026, 0, 0, 250);
$saldo('210406202600', '2.1.04.06', 2026, 0, 0, 150);
$saldo('210407202600', '2.1.04.07', 2026, 0, 0, 0);
$saldo('320101202600', '3.2.01.01', 2026, 0, 1350, 3500);
$saldo('320201202600', '3.2.02.01', 2026, 0, 0, 0);
$saldo('410101202600', '4.1.01.01', 2026, 0, 0, 0);
$saldo('510101202600', '5.1.01.01', 2026, 0, 0, 0);

// Saldo kecamatan lama posisi 4-6 (LABA DITAHAN) dari pembagian laba tahun 2025.
foreach ([4 => 2000, 5 => 100, 6 => 50] as $urut => $nilai) {
    $saldo('3308192026'.str_pad((string) $urut, 3, '0', STR_PAD_LEFT), '33.08.19', 2026, 0, 0, $nilai);
}

$now = date('Y-m-d H:i:s');
DB::table('alokasi_laba_desa')->insert([
    ['kd_kec' => '33.08.19', 'kd_desa' => '2001', 'kode_akun' => '2.1.04.02', 'tahun' => 2026, 'nominal' => 200, 'created_at' => $now, 'updated_at' => $now],
    ['kd_kec' => '33.08.19', 'kd_desa' => '2002', 'kode_akun' => '2.1.04.02', 'tahun' => 2026, 'nominal' => 300, 'created_at' => $now, 'updated_at' => $now],
]);

DB::table('transaksi_1')->insert([
    'tgl_transaksi' => '2026-01-02',
    'rekening_debit' => '3.2.01.01',
    'rekening_kredit' => '2.1.04.01',
    'keterangan_transaksi' => 'Kegiatan sosial kemasyarakatan dan bantuan RTM tahun 2025',
    'relasi' => '-',
    'jumlah' => 150,
    'id_user' => 1,
    'created_at' => $now,
    'updated_at' => $now,
]);

$desa = DB::table('desa')->where('kd_kec', '33.08.19')->orderBy('kd_desa')->get()
    ->map(fn ($d) => (object) [
        'kd_desa' => $d->kd_desa,
        'kode_desa' => $d->kode_desa,
        'kd_kec' => $d->kd_kec,
        'nama_desa' => $d->nama_desa,
        'sebutan' => (int) $d->sebutan,
        'sebutan_desa' => (object) ['sebutan_desa' => 'Desa'],
    ]);

$kec = (object) [
    'id' => '1',
    'kd_kec' => '33.08.19',
    'calk' => json_encode(['peraturan_desa' => 'Perdes 1', 'calk' => ['A' => '']]),
    'nama_lembaga_sort' => 'BUMDESMA DEMO',
    'nama_kec' => 'Kecamatan Demo',
    'nomor_bh' => 'SK Demo',
    'personalia' => collect(),
    'desa' => $desa,
];

$data = [
    'tahun' => 2026,
    'bulan' => '12',
    'hari' => '31',
    'type' => 'html',
    'tgl_kondisi' => '2026-12-31',
    'tanggal_kondisi' => 'Kecamatan Demo, 31 Desember 2026',
    'sub_judul' => 'Per 31 Desember 2026',
    'tgl' => 'Desember 2026',
    'nama_tgl' => 'Tahun 2026',
    'bulanan' => true,
    'harian' => true,
    'file_type' => '1',
    'kec' => $kec,
    'kab' => (object) ['nama_kab' => 'Kabupaten Demo'],
    'dir' => null,
    'tanda_tangan' => '',
    'logo' => '',
    'nama_lembaga' => 'BUMDesma Demo',
    'nama_kecamatan' => 'Kecamatan Demo',
    'nomor_usaha' => 'SK Demo',
    'info' => 'Alamat Demo',
    'email' => 'demo@example.test',
    'pointA' => '',
    'keterangan' => null,
    'laporan' => 'CALK',
];

$mode = $argv[1] ?? 'calk';
$methodName = $mode === 'neraca' ? 'neraca' : 'CALK';

$controller = new App\Http\Controllers\PelaporanController();
$method = (new ReflectionClass($controller))->getMethod($methodName);
$method->setAccessible(true);
$html = $method->invoke($controller, $data);

while (ob_get_level() > 0) {
    ob_end_clean();
}

echo $html;
