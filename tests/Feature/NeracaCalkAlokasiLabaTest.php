<?php

namespace Tests\Feature;

use App\Http\Controllers\PelaporanController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\TestCase;

class NeracaCalkAlokasiLabaTest extends TestCase
{
    private const LOKASI = 1;

    private const KEC = '33.08.19';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'tenant.suffix' => '_'.self::LOKASI,
            'tenant.is_kab' => false,
            'database.default' => 'neraca_calk_test',
            'database.connections.neraca_calk_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
        ]);
        DB::purge('neraca_calk_test');

        $schema = Schema::connection('neraca_calk_test');

        $schema->create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->string('uname')->nullable();
            $table->string('pass')->nullable();
            $table->integer('lokasi')->nullable();
            $table->string('level')->nullable();
            $table->string('jabatan')->nullable();
            $table->string('status')->nullable();
            $table->string('sejak')->nullable();
            $table->string('hingga')->nullable();
            $table->string('remember_token')->nullable();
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
        $schema->create('calk', function (Blueprint $table) {
            $table->increments('id');
            $table->string('lokasi')->nullable();
            $table->string('tanggal')->nullable();
            $table->text('catatan')->nullable();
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
        $schema->create('rekening_'.self::LOKASI, function (Blueprint $table) {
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
        $schema->create('saldo_'.self::LOKASI, function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('kode_akun');
            $table->integer('tahun');
            $table->integer('bulan');
            $table->double('debit')->default(0);
            $table->double('kredit')->default(0);
        });
        $schema->create('transaksi_'.self::LOKASI, function (Blueprint $table) {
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

        $migration = require database_path('migrations/2026_12_30_000000_create_alokasi_laba_desa_table.php');
        $migration->up();

        $this->withoutMiddleware();
        $this->seedBase();
        $this->actingAs(User::on('neraca_calk_test')->findOrFail(1));
        $this->withSession([
            'lokasi' => self::LOKASI,
            'lokasi_user' => self::LOKASI,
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
    }

    private function rekening(string $kode, string $nama, string $lev1, string $lev2, string $lev3, string $lev4, string $parentId): void
    {
        DB::table('rekening_'.self::LOKASI)->insert([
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
    }

    private function saldo(string $id, string $kode, int $tahun, int $bulan, float $debit, float $kredit): void
    {
        DB::table('saldo_'.self::LOKASI)->insert([
            'id' => $id,
            'kode_akun' => $kode,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'debit' => $debit,
            'kredit' => $kredit,
        ]);
    }

    private function seedBase(): void
    {
        DB::table('users')->insert([
            'id' => 1,
            'name' => 'Uji Alokasi',
            'lokasi' => self::LOKASI,
            'level' => '1',
            'jabatan' => '1',
            'status' => '1',
            'sejak' => '2018-01-01',
            'hingga' => null,
        ]);
        DB::table('kecamatan')->insert(['id' => self::LOKASI, 'kd_kec' => self::KEC, 'tgl_pakai' => '2018-01-01']);
        DB::table('sebutan_desa')->insert(['id' => 1, 'sebutan_desa' => 'Desa']);
        DB::table('desa')->insert([
            ['kd_desa' => '2001', 'kode_desa' => '33.08.19.2001', 'kd_kec' => self::KEC, 'nama_desa' => 'Tembelanggunung', 'sebutan' => 1],
            ['kd_desa' => '2002', 'kode_desa' => '33.08.19.2002', 'kd_kec' => self::KEC, 'nama_desa' => 'Pamutuh', 'sebutan' => 1],
            ['kd_desa' => '3001', 'kode_desa' => '33.08.19.3001', 'kd_kec' => '33.08.20', 'nama_desa' => 'Desa Kecamatan Lain', 'sebutan' => 1],
        ]);

        // Hierarki COA agar Neraca/CALK menampilkan akun sesuai struktur laporan.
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

        $this->rekening('1.1.01.01', 'Kas Tunai', '1', '1', '1', '1', '111');
        $this->rekening('2.1.04.01', 'Kegiatan sosial kemasyarakatan dan bantuan RTM', '2', '1', '4', '1', '211');
        $this->rekening('2.1.04.02', 'Utang Laba Bagian Desa', '2', '1', '4', '2', '211');
        $this->rekening('2.1.04.03', 'Pelatihan masyarakat dan kelompok pemanfaat umum', '2', '1', '4', '3', '211');
        $this->rekening('2.1.04.05', 'Utang Laba untuk Peningkatan Kapasitas', '2', '1', '4', '5', '211');
        $this->rekening('2.1.04.06', 'Utang Laba untuk Dana Sosial', '2', '1', '4', '6', '211');
        $this->rekening('2.1.04.07', 'Utang Laba untuk Cadangan Khusus', '2', '1', '4', '7', '211');
        $this->rekening('3.2.01.01', 'Laba Ditahan', '3', '2', '1', '1', '311');
        $this->rekening('3.2.02.01', 'Laba/Rugi Tahun Berjalan', '3', '2', '2', '1', '312');
        $this->rekening('4.1.01.01', 'Pendapatan Jasa', '4', '1', '1', '1', '0');
        $this->rekening('5.1.01.01', 'Biaya Operasional', '5', '1', '1', '1', '0');

        // Neraca 2025 seimbang: Kas 3.500 = Pendapatan 4.500 - Biaya 1.000.
        $this->saldo('110101202500', '1.1.01.01', 2025, 0, 3500, 0);
        $this->saldo('410101202500', '4.1.01.01', 2025, 0, 0, 4500);
        $this->saldo('510101202500', '5.1.01.01', 2025, 0, 1000, 0);

        // Saldo kecamatan lama posisi 1-6 (posisi > 3 adalah LABA DITAHAN).
        foreach ([1 => 111, 2 => 222, 3 => 333, 4 => 1000, 5 => 150, 6 => 50] as $urut => $nilai) {
            $this->saldo(str_replace('.', '', self::KEC).'2025'.str_pad((string) $urut, 3, '0', STR_PAD_LEFT), self::KEC, 2025, 0, 0, $nilai);
        }
    }

    private function payload(): array
    {
        return [
            'tgl_kondisi' => '2025-12-31',
            'tgl_mad' => '02/01/2026',
            'surplus' => '3500',
            'alokasi' => [
                '2.1.04.01' => '150.00',
                '2.1.04.02' => '999.00',
                '2.1.04.03' => '300.00',
                '2.1.04.05' => '250.00',
                '2.1.04.06' => '150.00',
                '2.1.04.07' => '0.00',
            ],
            'desa' => [
                '2001' => '200.00',
                '2002' => '300.00',
                '3001' => '999.00',
            ],
            'laba_ditahan' => [
                4 => '2,000.00',
                5 => '100.00',
                6 => '50.00',
            ],
        ];
    }

    private function jalankanTutupBukuDanAlokasi(): void
    {
        $this->post('/transaksi/tutup_buku', [
            'tahun' => 2025,
            'tgl_pakai' => '2018-01-01',
            'pembagian_laba' => 'false',
            'jumlah_riwayat' => 1,
            'total_riwayat' => 1,
        ])->assertRedirect('/transaksi/tutup_buku');

        $this->postJson('/transaksi/simpan_laba', $this->payload())
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    private function kecObject(): object
    {
        $desa = DB::table('desa')
            ->where('kd_kec', self::KEC)
            ->orderBy('kd_desa')
            ->get()
            ->map(fn ($d) => (object) [
                'kd_desa' => $d->kd_desa,
                'kode_desa' => $d->kode_desa,
                'kd_kec' => $d->kd_kec,
                'nama_desa' => $d->nama_desa,
                'sebutan' => (int) $d->sebutan,
                'sebutan_desa' => (object) ['sebutan_desa' => 'Desa'],
            ]);

        return (object) [
            'id' => (string) self::LOKASI,
            'kd_kec' => self::KEC,
            'calk' => json_encode(['peraturan_desa' => 'Perdes 1', 'calk' => ['A' => '']]),
            'nama_lembaga_sort' => 'BUMDESMA DEMO',
            'nama_kec' => 'Kecamatan Demo',
            'nomor_bh' => 'SK Demo',
            'personalia' => collect(),
            'desa' => $desa,
        ];
    }

    private function dataLaporan(string $laporan, string $bulan, string $hari, string $tglKondisi): array
    {
        return [
            'tahun' => 2026,
            'bulan' => $bulan,
            'hari' => $hari,
            'laporan' => $laporan,
            'type' => 'html',
            'tgl_kondisi' => $tglKondisi,
            'tanggal_kondisi' => 'Kecamatan Demo, '.$tglKondisi,
            'sub_judul' => 'Tahun 2026',
            'tgl' => '2026',
            'nama_tgl' => 'Tahun 2026',
            'bulanan' => true,
            'harian' => true,
            'file_type' => '1',
            'kec' => $this->kecObject(),
            'kecamatan' => null,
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
        ];
    }

    private function renderReport(string $method, array $data): string
    {
        $controller = new PelaporanController();
        $ref = new ReflectionClass($controller);
        $m = $ref->getMethod($method);
        $m->setAccessible(true);

        return $m->invoke($controller, $data);
    }

    private function teks(string $html): string
    {
        return preg_replace('/\s+/', ' ', strip_tags($html));
    }

    private function nominal(string $teks, string $label): float
    {
        $this->assertSame(
            1,
            preg_match('/'.preg_quote($label, '/').'\s+Rp?\.?\s*([\d,]+\.\d{2})/', $teks, $m),
            'Label "'.$label.'" dengan nominal harus tampil pada laporan.'
        );

        return (float) str_replace(',', '', $m[1]);
    }

    private function nominalPolos(string $teks, string $label): float
    {
        $this->assertSame(
            1,
            preg_match('/'.preg_quote($label, '/').'\s+([\d,]+\.\d{2})/', $teks, $m),
            'Label "'.$label.'" dengan nominal harus tampil pada laporan.'
        );

        return (float) str_replace(',', '', $m[1]);
    }

    private function assertNeracaSeimbang(string $teks, string $konteks): void
    {
        $aset = $this->nominalPolos($teks, 'Jumlah Aset');
        $kewajiban = $this->nominalPolos($teks, 'Jumlah Kewajiban');
        $ekuitas = $this->nominalPolos($teks, 'Jumlah Ekuitas');
        $totalKewajibanEkuitas = $this->nominalPolos($teks, 'Jumlah Liabilitas + Ekuitas');

        $this->assertEqualsWithDelta(3500.0, $aset, 0.001, $konteks.': total aset harus 3.500.');
        $this->assertEqualsWithDelta(1350.0, $kewajiban, 0.001, $konteks.': total kewajiban (2.1.04.*) harus 1.350.');
        $this->assertEqualsWithDelta(2150.0, $ekuitas, 0.001, $konteks.': total ekuitas (laba ditahan) harus 2.150.');
        $this->assertEqualsWithDelta(3500.0, $totalKewajibanEkuitas, 0.001, $konteks.': liabilitas + ekuitas harus 3.500.');
        $this->assertEqualsWithDelta(0.0, $aset - ($kewajiban + $ekuitas), 0.001, $konteks.': Neraca harus balance.');
        $this->assertEqualsWithDelta($aset, $totalKewajibanEkuitas, 0.001, $konteks.': aset = kewajiban + ekuitas.');
    }

    private function assertGrupAlokasiNeracaTampil(string $teks, string $konteks): void
    {
        $this->assertSame(
            1,
            preg_match('/2\.1\.04\.\s+Utang Laba\s+([\d,]+\.\d{2})/', $teks, $m),
            $konteks.': akun 2.1.04 (kewajiban alokasi laba) harus tampil di Neraca.'
        );
        $this->assertEqualsWithDelta(
            1350.0,
            (float) str_replace(',', '', $m[1]),
            0.001,
            $konteks.': saldo akun 2.1.04 di Neraca harus sama dengan total input alokasi laba.'
        );
    }

    private function assertAkunAlokasiTampil(string $teks, string $konteks): void
    {
        $expected = [
            'Kegiatan sosial kemasyarakatan dan bantuan RTM' => 150.0,
            'Utang Laba Bagian Desa' => 500.0,
            'Pelatihan masyarakat dan kelompok pemanfaat umum' => 300.0,
            'Utang Laba untuk Peningkatan Kapasitas' => 250.0,
            'Utang Laba untuk Dana Sosial' => 150.0,
            'Utang Laba untuk Cadangan Khusus' => 0.0,
        ];
        foreach ($expected as $nama => $nominal) {
            $this->assertEqualsWithDelta(
                $nominal,
                $this->nominalPolos($teks, $nama),
                0.001,
                $konteks.': akun '.$nama.' harus tampil dengan saldo sesuai input.'
            );
        }
    }

    private function assertAlokasiCalkKonsisten(string $teks, string $konteks, bool $setelahMad = true): void
    {
        $this->assertStringNotContainsString(
            'Ada selisih antara Jumlah Aset dan Jumlah Liabilitas + Ekuitas',
            $teks,
            $konteks.': CALK tidak boleh menampilkan selisih.'
        );
        $this->assertNeracaSeimbang($teks, $konteks);
        $this->assertAkunAlokasiTampil($teks, $konteks);

        $this->assertEqualsWithDelta(
            1350.0,
            $this->nominalPolos($teks, 'Jumlah Alokasi Laba'),
            0.001,
            $konteks.': jumlah alokasi laba (2.1.04.*) harus sama dengan total input.'
        );
        $this->assertEqualsWithDelta(
            2150.0,
            $this->nominalPolos($teks, 'Jumlah LABA DITAHAN'),
            0.001,
            $konteks.': jumlah LABA DITAHAN harus sama dengan input.'
        );
        $this->assertEqualsWithDelta(
            3500.0,
            $this->nominalPolos($teks, 'Total Alokasi Laba Usaha'),
            0.001,
            $konteks.': total alokasi laba usaha harus sama dengan surplus 3.500.'
        );
        $this->assertEqualsWithDelta(
            2000.0,
            $this->nominalPolos($teks, 'Penambahan Modal DBM'),
            0.001,
            $konteks.': komponen LABA DITAHAN Penambahan Modal DBM harus 2.000.'
        );
        $this->assertEqualsWithDelta(
            100.0,
            $this->nominalPolos($teks, 'Penambahan Investasi Usaha'),
            0.001,
            $konteks.': komponen LABA DITAHAN Penambahan Investasi Usaha harus 100.'
        );
        $this->assertEqualsWithDelta(
            50.0,
            $this->nominalPolos($teks, 'Pendirian Unit Usaha'),
            0.001,
            $konteks.': komponen LABA DITAHAN Pendirian Unit Usaha harus 50.'
        );

        // Breakdown per desa pada bagian Alokasi Laba / Laba Bagian Desa.
        $this->assertMatchesRegularExpression(
            '/Tembelanggunung\s+200\.00/',
            $teks,
            $konteks.': nominal desa Tembelanggunung harus sama dengan input (200).'
        );
        $this->assertMatchesRegularExpression(
            '/Pamutuh\s+300\.00/',
            $teks,
            $konteks.': nominal desa Pamutuh harus sama dengan input (300).'
        );

        if ($setelahMad) {
            $this->assertMatchesRegularExpression(
                '/Desa Tembelanggunung\s*:\s*0\.00\s+200\.00\s+200\.00/',
                $teks,
                $konteks.': tabel bagian desa harus menampilkan Tahun ini = input (200).'
            );
            $this->assertMatchesRegularExpression(
                '/Desa Pamutuh\s*:\s*0\.00\s+300\.00\s+300\.00/',
                $teks,
                $konteks.': tabel bagian desa harus menampilkan Tahun ini = input (300).'
            );
        } else {
            // Sebelum tanggal MAD, kolom Tahun ini pada tabel naratif lama tetap 0 (perilaku live).
            $this->assertMatchesRegularExpression(
                '/Desa Tembelanggunung\s*:\s*0\.00\s+0\.00\s+0\.00/',
                $teks,
                $konteks.': sebelum tanggal MAD kolom Tahun ini tabel lama harus 0.'
            );
        }
    }

    public function test_neraca_balance_dan_akun_alokasi_tampil_setelah_tutup_buku_dan_alokasi_laba(): void
    {
        $this->jalankanTutupBukuDanAlokasi();

        // Neraca periode 2026 (saldo setelah alokasi laba 2025).
        $html = $this->renderReport('neraca', $this->dataLaporan('Neraca', '12', '31', '2026-12-31'));
        $teks = $this->teks($html);
        $this->assertNeracaSeimbang($teks, 'Neraca 2026');
        $this->assertGrupAlokasiNeracaTampil($teks, 'Neraca 2026');

        // Neraca Awal Tahun 2026 (view tutup buku, saldo bulan 0).
        $htmlTutup = $this->renderReport('neraca_tutup_buku', $this->dataLaporan('Neraca', '1', '1', '2026-01-01'));
        $teksTutup = $this->teks($htmlTutup);
        $this->assertNeracaSeimbang($teksTutup, 'Neraca Awal Tahun 2026');
        $this->assertGrupAlokasiNeracaTampil($teksTutup, 'Neraca Awal Tahun 2026');
    }

    public function test_calk_menampilkan_alokasi_laba_dan_desa_konsisten_dengan_neraca_setelah_tutup_buku_dan_alokasi_laba(): void
    {
        $this->jalankanTutupBukuDanAlokasi();

        // CALK periode 2026.
        $html = $this->renderReport('CALK', $this->dataLaporan('CALK', '12', '31', '2026-12-31'));
        $teks = $this->teks($html);
        $this->assertAlokasiCalkKonsisten($teks, 'CALK 2026');

        // CALK Awal Tahun 2026 (view tutup buku; tgl_kondisi 1 Jan sebelum tgl_mad 2 Jan).
        $htmlTutup = $this->renderReport('CALK_tutup_buku', $this->dataLaporan('CALK', '1', '1', '2026-01-01'));
        $teksTutup = $this->teks($htmlTutup);
        $this->assertAlokasiCalkKonsisten($teksTutup, 'CALK Awal Tahun 2026', false);
    }
}
