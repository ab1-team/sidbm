<?php

namespace Tests\Feature;

use App\Utils\Keuangan;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LaporanCalkAlokasiPadesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'tenant.suffix' => '_107',
            'database.default' => 'calk_test',
            'database.connections.calk_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        Schema::connection('calk_test')->create('saldo_107', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('kode_akun');
            $table->integer('tahun');
            $table->integer('bulan');
            $table->integer('debit')->default(999999);
            $table->integer('kredit');
        });

        foreach ([2024 => 100, 2025 => 200, 2026 => 300] as $tahun => $nilai) {
            $this->saldo('107001', $tahun, '0', $nilai);
            foreach ([4, 2, 6, 1, 5, 3] as $urut) {
                $this->saldo('107', $tahun, '00'.$urut, $nilai + $urut);
            }
        }
        $this->saldo('107001', 2026, '1', 9000, 1);
    }

    private function saldo(string $kode, int $tahun, string $suffix, int $nilai, int $bulan = 0): void
    {
        DB::table('saldo_107')->insert([
            'id' => $kode.$tahun.$suffix, 'kode_akun' => $kode,
            'tahun' => $tahun, 'bulan' => $bulan, 'kredit' => $nilai,
        ]);
    }

    public function test_rekap_hanya_menghitung_kredit_saldo_awal_sampai_tahun_laporan(): void
    {
        $keuangan = new Keuangan;
        foreach ([2026 => [300, 300, 600], 2025 => [100, 200, 300]] as $tahun => $nilai) {
            $rekap = $keuangan->rekapPembagianLabaDesa(collect(['107001', '107002']), $tahun);
            $this->assertEquals([
                'sampai_tahun_lalu' => $nilai[0], 'tahun_terakhir' => $nilai[1], 'total' => $nilai[2],
            ], $rekap['107001']);
            $this->assertEquals(0, $rekap['107002']['total']);
        }

        $rekap = $keuangan->rekapPembagianLabaKec('107', 2026);
        foreach (range(1, 6) as $urut) {
            $this->assertEquals([
                'sampai_tahun_lalu' => 300 + 2 * $urut,
                'tahun_terakhir' => 300 + $urut,
                'total' => 600 + 3 * $urut,
            ], $rekap[$urut]);
        }
    }

    public function test_redaksi_laba_ditahan_tahun_dan_tanpa_poin_tiga(): void
    {
        $keuangan = new Keuangan;
        $data = [
            'kec' => (object) [
                'calk' => '{"peraturan_desa":""}', 'nama_lembaga_sort' => 'BUMDes',
                'nama_kec' => 'Contoh', 'nomor_bh' => '', 'personalia' => [],
                'desa' => [(object) [
                    'kode_desa' => '107001', 'nama_desa' => 'Maju',
                    'sebutan_desa' => (object) ['sebutan_desa' => 'Desa'],
                ]],
            ],
            'rekap_pades' => $keuangan->rekapPembagianLabaDesa(['107001'], 2026),
            'rekap_masyarakat' => $keuangan->rekapPembagianLabaKec('107', 2026),
            'tahun' => 2026, 'bulan' => 1, 'hari' => 1, 'tgl_mad' => '2026-01-02',
            'tgl' => '2026', 'nama_tgl' => '2026', 'sub_judul' => '2026',
            'type' => 'html', 'laporan' => 'CALK', 'akun1' => [], 'kredit' => 0, 'debit' => 0,
            'logo' => '', 'nama_lembaga' => '', 'nama_kecamatan' => '', 'nomor_usaha' => '',
            'info' => '', 'pointA' => '', 'keterangan' => null, 'tanda_tangan' => '',
            'tgl_kondisi' => '2026-01-02',
        ];

        foreach (['pelaporan.view.calk', 'pelaporan.view.tutup_buku.calk'] as $view) {
            $html = view($view, $data)->render();
            $teks = preg_replace('/\\s+/', ' ', strip_tags($html));
            $this->assertStringContainsString('Laba Ditahan s.d. Tahun 2025', $teks);
            $this->assertStringContainsString('Laba ditahan s.d tahun 2024 Rp. 930.00', $teks);
            $this->assertStringContainsString('Laba ditahan dari pembagian laba tahun 2025 Rp. 915.00', $teks);
            $this->assertStringNotContainsString('Laba Ditahan untuk Penambahan Modal Kegiatan DBM', $teks);
            $this->assertStringNotContainsString('Laba Ditahan untuk Penambahan Investasi Usaha', $teks);
            $this->assertStringNotContainsString('Laba Ditahan untuk Pendirian Unit Usaha', $teks);
        }
    }

    public function test_kolom_calk_dan_total_sebelum_dan_saat_mad(): void
    {
        $keuangan = new Keuangan;
        $data = [
            'kec' => (object) [
                'calk' => '{"peraturan_desa":""}', 'nama_lembaga_sort' => 'BUMDes',
                'nama_kec' => 'Contoh', 'nomor_bh' => '', 'personalia' => [],
                'desa' => [(object) [
                    'kode_desa' => '107001', 'nama_desa' => 'Maju',
                    'sebutan_desa' => (object) ['sebutan_desa' => 'Desa'],
                ]],
            ],
            'rekap_pades' => $keuangan->rekapPembagianLabaDesa(['107001'], 2026),
            'rekap_masyarakat' => $keuangan->rekapPembagianLabaKec('107', 2026),
            'tahun' => 2026, 'bulan' => 1, 'hari' => 1, 'tgl_mad' => '2026-01-02',
            'tgl' => '2026', 'nama_tgl' => '2026', 'sub_judul' => '2026',
            'type' => 'html', 'laporan' => 'CALK', 'akun1' => [], 'kredit' => 0, 'debit' => 0,
            'logo' => '', 'nama_lembaga' => '', 'nama_kecamatan' => '', 'nomor_usaha' => '',
            'info' => '', 'pointA' => '', 'keterangan' => null, 'tanda_tangan' => '',
        ];

        foreach (['pelaporan.view.calk', 'pelaporan.view.tutup_buku.calk'] as $view) {
            foreach (['2026-01-01' => '0.00 300.00', '2026-01-02' => '300.00 600.00'] as $tanggal => $nilai) {
                $html = view($view, $data + ['tgl_kondisi' => $tanggal])->render();
                $teks = preg_replace('/\s+/', ' ', strip_tags($html));
                $this->assertStringContainsString('Desa Maju : 300.00 '.$nilai, $teks);
                $this->assertStringContainsString('302.00', $teks);
                if ($tanggal < $data['tgl_mad']) {
                    $this->assertStringNotContainsString('301.00', $teks);
                } else {
                    $this->assertStringContainsString('301.00', $teks);
                }
                if ($view === 'pelaporan.view.calk') {
                    $this->assertStringContainsString('s/d Tahun 2024 Tahun 2025 s/d Tahun 2025', $teks);
                    $this->assertStringNotContainsString('s/d Tahun 2026', $teks);
                }
            }
        }
    }
}
