@php
    use App\Utils\Keuangan;
    $keuangan = new Keuangan();

    $saldo_aset = 0;
    $calk = json_decode($kec->calk, true);
    $peraturan_desa = $calk['peraturan_desa'];

    $calk = [];
    foreach ($rekap_masyarakat as $urut => $alokasi) {
        $calk[$urut - 1] = [
            'th_lalu' => $alokasi['sampai_tahun_lalu'],
            'th_ini' => $tgl_kondisi >= $tgl_mad ? $alokasi['tahun_terakhir'] : 0,
        ];
    }
@endphp

@extends('pelaporan.layout.base')

@section('content')
    <style>
        ol,
        ul {
            margin-left: unset;
        }

        .pointA *:first-child {
            margin-top: 0;
        }
    </style>
    <table border="0" width="100%" cellspacing="0" cellpadding="0">
        <tr>
            <td colspan="3" align="center">
                <div style="font-size: 18px;">
                    <b>CATATAN ATAS LAPORAN KEUANGAN</b>
                </div>
                <div style="font-size: 18px; text-transform: uppercase;">
                    <b>{{ $kec->nama_lembaga_sort }}</b>
                </div>
                <div style="font-size: 16px;">
                    <b>{{ strtoupper($sub_judul) }}</b>
                </div>
            </td>
        </tr>
        <tr>
            <td colspan="3" height="5"></td>
        </tr>
    </table>

    <ol style="list-style: upper-alpha;">
        <li>
            <div style="text-transform: uppercase;">Gambaran Umum</div>
            @if ($pointA)
                <div style="text-align: justify" class="pointA">
                    {!! $pointA !!}
                </div>
            @else
                <div style="text-align: justify">
                    {{ $kec->nama_lembaga_sort }} adalah Badan Usaha yang didirikan dari transformasi UPK PNPM-MPd dengan
                    kegiatan usaha Dana Bergulir Masyarakat (DBM) melalui produk usahanya SPP dan UEP. Dalam
                    perkembangannya sebagian dari laba DBM UPK PNPM-MPd sesuai PP 11 tahun 2021 dapat digunakan untuk
                    membentuk unit usaha sebagaimana yang disebut dalam aktifitas investasi.
                </div>

                <p style="text-align: justify">
                    Bumdesma Lkd setelah didirikan sesuai ketentuan PP 11 tahun 2021 dilaksanakan transformasi
                    sesuai Permendesa
                    PDTT Nomor 15 tahun 2021 yang meliputi pengalihan aset, pengalihan kelembagaan, pengalihan
                    personil, dan
                    pengalihan kegiatan usaha. Modal awal Pendirian Bumdesma Lkd sesuai dengan ketentuan tersebut
                    adalah berasal
                    dari keseluruhan pengalihan keseluruhan aset DBM Eks PNPM MPd (Permendesa PDTT 15 tahun 2021
                    Pasal 5) yang
                    dicatat sebagai Ekuitas Bumdesma Lkd ditambah dengan Penyertaan Modal Desa. Yang kemudian
                    didalam laporan
                    posisi keuangan ekuitas yang berasal dari Aset DBM Eks PNPM Mpd disebut Modal Masyarakat Desa
                    (Permendesa
                    PDTT 15 tahun 2021 Pasal 6).
                </p>
                <p style="text-align: justify">
                    Sesuai dengan ketentuan UU Cipta Kerja No 11 Tahun 2020 bahwa Menetapkan status Badan hukum BUM
                    Desa pada
                    ketentuan Pasal 117 "bahwa Badan Usaha Milik Desa yang selanjutnya disebut BUM Desa adalah Badan
                    hukum yang
                    didirikan oleh desa dan atau bersama desa-desa guna mengelola usaha, memanfaatkan aset,
                    mengembangkan
                    investasi dan produktivitas, menyediakan jasa pelayanan, dan atau jenis usaha lainnya untuk
                    sebesar-besarnya
                    kesejahteraan masyarakat desa." Status inilah yang menjadi dasar hukum pelaksanaan usaha
                    didirikan dengan
                    kegiatan Usaha Utama DBM.
                </p>
                <p style="text-align: justify">
                    {{ $kec->nama_lembaga_sort }} didirikan di {{ $kec->nama_kec }} berdasarkan PERATURAN BERSAMA
                    KEPALA DESA
                    NOMOR {{ $peraturan_desa }} dan mendapatkan Sertifikat Badan Hukum dari Menteri Hukum dan Hak
                    Asasi Manusia
                    No. {{ $kec->nomor_bh }}. {{ $kec->nama_lembaga_sort }}
                    menjalankan usaha
                    pinjaman Dana Bergulir Masyarakat yang masuk dalam kategori usaha mikrofinance dan berdomisili
                    di {{ $kec->nama_kec }}
                    dengan perangkat organisasi sebagai berikut:
                </p>
            @endif
            <table style="margin-top: -10px; margin-left: 15px;">
                @foreach ($kec->personalia as $personalia)
                    <tr>
                        <td style="padding: 0px; 4px;">{{ $personalia->sebutan }}</td>
                        <td style="padding: 0px; 4px;">:</td>
                        <td style="padding: 0px; 4px;">
                            {{ $personalia->nama }}
                        </td>
                    </tr>
                @endforeach
            </table>
        </li>
        <li style="margin-top: 12px;">
            <div style="text-transform: uppercase;">
                Ikhtisar Kebijakan Akutansi
            </div>
            <ol>
                <li>
                    Pernyataan Kepatuhan
                    <ol style="list-style: lower-alpha;">
                        <li>
                            Laporan keuangan disusun menggunakan Standar Akuntansi Keuangan
                            Perusahaan Jasa Keuangan
                        </li>
                        <li>Dasar Penyusunan Kepmendesa 136 Tahun 2022</li>
                        <li>
                            Dasar penyusunan laporan keuangan adalah biaya historis dan
                            menggunakan asumsi dasar akrual. Mata uang penyajian yang digunakan untuk menyusun laporan
                            keuangan ini adalah Rupiah.
                        </li>
                    </ol>
                </li>
                <li>
                    Piutang Usaha Bersih
                    <div>
                        Penyajian piutang dalam laporan keuangan dilakukan dengan cara menyajikan nilai bersih yang dapat
                        direalisasikan (net realizable value). Nilai bersih yang dapat direalisasikan adalah selisih antara
                        nilai nominal piutang dengan penyisihan piutang.
                    </div>
                </li>
                <li>
                    Aset Tetap (berwujud dan tidak berwujud)
                    <ol style="list-style: lower-alpha;">
                        <li>
                            Aset tetap dicatat sebesar biaya perolehannya pada saat aset
                            tersebut dimiliki secara hukum oleh Bumdesma Lkd.
                        </li>
                        <li>
                            Aset tetap (berwujud dan tidak berwujud) disusutkan/amortisasi menggunakan metode garis lurus
                            tanpa nilai residu.
                        </li>
                    </ol>
                </li>
                <li>
                    Pengakuan Pendapatan dan Beban
                    <ol style="list-style: lower-alpha;">
                        <li>
                            Jasa piutang kelompok dan lembaga lain yang sudah memasuki
                            jatuh tempo pembayaran diakui sebagai pendapatan meskipun tidak diterbitkan kuitansi sebagai
                            bukti pembayaran jasa piutang. Sedangkan denda keterlambatan pembayaran/pinalti diakui
                            sebagai pendapatan pada saat diterbitkan kuitansi pembayaran.
                        </li>
                        <li>
                            Adapun kewajiban bayar atas kebutuhan operasional, pemasaran
                            maupun non operasional pada suatu periode operasi tertentu sebagai akibat
                            telah menikmati manfaat/menerima fasilitas, maka hal tersebut sudah wajib diakui
                            sebagai beban meskipun belum diterbitkan kuitansi pembayaran.
                        </li>
                    </ol>
                </li>
                <li>
                    Pajak Penghasilan
                    <div>
                        Pajak Penghasilan mengikuti ketentuan perpajakan yang berlaku di Indonesia
                    </div>
                </li>
            </ol>
        </li>
        <li style="margin-top: 12px;">
            <div style="text-transform: uppercase;">
                Informasi Tambahan Laporan Keuangan
            </div>
            <div>
                <table border="0" width="100%" cellspacing="0" cellpadding="0" style="font-size: 11px;">
                    <tr>
                        <td colspan="3" height="5"></td>
                    </tr>
                    <tr style="background: #000; color: #fff;">
                        <td width="30">Kode</td>
                        <td width="300">Nama Akun</td>
                        <td align="right">Saldo</td>
                    </tr>
                    <tr>
                        <td colspan="3" height="2"></td>
                    </tr>

                    @foreach ($akun1 as $lev1)
                        @php
                            $sum_akun1 = 0;
                        @endphp
                        <tr style="background: rgb(74, 74, 74); color: #fff;">
                            <td height="20" colspan="3" align="center">
                                <b>{{ $lev1->kode_akun }}. {{ $lev1->nama_akun }}</b>
                            </td>
                        </tr>
                        @foreach ($lev1->akun2 as $lev2)
                            <tr style="background: rgb(167, 167, 167); font-weight: bold;">
                                <td>{{ $lev2->kode_akun }}.</td>
                                <td colspan="2">{{ $lev2->nama_akun }}</td>
                            </tr>

                            @foreach ($lev2->akun3 as $lev3)
                                @php
                                    $sum_saldo = 0;
                                    $akun_lev4 = [];
                                @endphp

                                @foreach ($lev3->rek as $rek)
                                    @php
                                        $saldo = $keuangan->komSaldo($rek);
                                        if ($rek->kode_akun == '3.2.02.01') {
                                            $saldo = $keuangan->laba_rugi($tgl_kondisi);
                                        }

                                        $sum_saldo += $saldo;

                                        $akun_lev4[] = [
                                            'kode_akun' => $rek->kode_akun,
                                            'nama_akun' => $rek->nama_akun,
                                            'saldo' => $saldo,
                                        ];
                                    @endphp
                                @endforeach

                                @php
                                    if ($lev1->lev1 == '1') {
                                        $debit += $sum_saldo;
                                    } else {
                                        $kredit += $sum_saldo;
                                    }

                                    $sum_akun1 += $sum_saldo;
                                @endphp

                                <tr style="background: rgb(200,200,200);">
                                    <td>{{ $lev3->kode_akun }}.</td>
                                    <td>{{ $lev3->nama_akun }}</td>
                                    @if ($sum_saldo < 0)
                                        <td align="right">({{ number_format($sum_saldo * -1, 2) }})</td>
                                    @else
                                        <td align="right">{{ number_format($sum_saldo, 2) }}</td>
                                    @endif
                                </tr>

                                @foreach ($akun_lev4 as $lev4)
                                    @php
                                        $bg = 'rgb(230, 230, 230)';
                                        if ($loop->iteration % 2 == 0) {
                                            $bg = 'rgba(255, 255, 255)';
                                        }
                                    @endphp
                                    <tr style="background: rgb(255,255,255);">
                                        <td>{{ $lev4['kode_akun'] }}.</td>
                                        <td>{{ $lev4['nama_akun'] }}</td>
                                        @if ($lev4['saldo'] < 0)
                                            <td align="right">({{ number_format($lev4['saldo'] * -1, 2) }})</td>
                                        @else
                                            <td align="right">{{ number_format($lev4['saldo'], 2) }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            @endforeach
                        @endforeach

                        <tr style="background: rgb(167, 167, 167); font-weight: bold;">
                            <td height="20" colspan="2" align="left">
                                <b>Jumlah {{ $lev1->nama_akun }}</b>
                            </td>
                            <td align="right">{{ number_format($sum_akun1, 2) }}</td>
                        </tr>
                        <tr>
                            <td colspan="3" height="2"></td>
                        </tr>

                        @php
                            if ($lev1->lev1 == '1') {
                                $saldo_aset = $sum_akun1;
                            }
                        @endphp
                    @endforeach
                    <tr style="background: rgb(167, 167, 167); font-weight: bold;">
                        <td height="20" colspan="2" align="left">
                            <b>Jumlah Liabilitas + Ekuitas </b>
                        </td>
                        <td align="right">{{ number_format($kredit, 2) }}</td>
                    </tr>
                </table>
            </div>

            @php
                $saldo_aset = $saldo_aset;
                $kredit = $kredit;

                $saldo_calk = round($saldo_aset - $kredit, 2);
                if ($saldo_calk < 0) {
                    $saldo_calk *= -1;
                }
            @endphp

            @if ($saldo_calk != '0')
                <div style="color: #f44335">
                    Ada selisih antara Jumlah Aset dan Jumlah Liabilitas + Ekuitas sebesar
                    <b>Rp. {{ number_format($saldo_aset - $kredit, 2) }}</b>
                </div>
            @endif
        </li>
        <li style="margin-top: 12px;">
            <div style="text-transform: uppercase;">
                Pembagian Laba Usaha
            </div>
            @if (isset($rekening_alokasi) && count($rekening_alokasi) > 0)
                @php
                    $jumlah_alokasi_calk = 0;
                    $jumlah_laba_ditahan_calk = 0;
                    $label_laba_ditahan = [
                        4 => 'Penambahan Modal DBM',
                        5 => 'Penambahan Investasi Usaha',
                        6 => 'Pendirian Unit Usaha',
                    ];
                @endphp
                <div style="margin: 6px 0;">Alokasi Laba Usaha Tahun {{ $tahun - 1 }}</div>
                <table style="margin-left: 15px; margin-bottom: 6px;">
                    <tr>
                        <td class="b">Kode</td>
                        <td class="b">Nama Akun</td>
                        <td class="b" width="90" align="right">Saldo</td>
                    </tr>
                    @foreach ($rekening_alokasi as $rek)
                        @php
                            $nominal_alokasi = floatval($saldo_alokasi[$rek->kode_akun] ?? 0);
                            $jumlah_alokasi_calk += $nominal_alokasi;
                        @endphp
                        <tr>
                            <td>{{ $rek->kode_akun }}</td>
                            <td>{{ $rek->nama_akun }}</td>
                            <td align="right">{{ number_format($nominal_alokasi, 2) }}</td>
                        </tr>
                        @if (isset($akun_bagian_desa) && $akun_bagian_desa && $rek->kode_akun === $akun_bagian_desa->kode_akun)
                            @foreach (($alokasi_laba_desa ?? collect()) as $desaRow)
                                <tr>
                                    <td></td>
                                    <td style="padding-left: 20px !important;">{{ $desaRow->nama_desa }}</td>
                                    <td align="right">{{ number_format(floatval($desaRow->nominal), 2) }}</td>
                                </tr>
                            @endforeach
                        @endif
                    @endforeach
                    <tr style="font-weight: bold;">
                        <td colspan="2">Jumlah Alokasi Laba</td>
                        <td align="right">{{ number_format($jumlah_alokasi_calk, 2) }}</td>
                    </tr>
                    <tr>
                        <td colspan="3"><b>LABA DITAHAN</b></td>
                    </tr>
                    @foreach ($label_laba_ditahan as $urut => $label)
                        @php
                            $nominal_ditahan = floatval($rekap_masyarakat[$urut]['tahun_terakhir'] ?? 0);
                            $jumlah_laba_ditahan_calk += $nominal_ditahan;
                        @endphp
                        <tr>
                            <td></td>
                            <td>{{ $label }}</td>
                            <td align="right">{{ number_format($nominal_ditahan, 2) }}</td>
                        </tr>
                    @endforeach
                    <tr style="font-weight: bold;">
                        <td colspan="2">Jumlah LABA DITAHAN</td>
                        <td align="right">{{ number_format($jumlah_laba_ditahan_calk, 2) }}</td>
                    </tr>
                    <tr style="background: rgb(74, 74, 74); color: #fff; font-weight: bold;">
                        <td colspan="2">Total Alokasi Laba Usaha</td>
                        <td align="right">{{ number_format($jumlah_alokasi_calk + $jumlah_laba_ditahan_calk, 2) }}</td>
                    </tr>
                </table>
            @endif
            <ol>
                <li>
                    Pembagian atas laba usaha dibagi menjadi Laba dibagikan dan Laba ditahan.
                </li>
                <li>
                    Mendasar kepada Permendesa PDTT Nomor 15 Tahun 2021 maka ketentuan pembagian laba Bumdesma Lkd adalah
                    sebagai
                    berikut:
                    <ol style="list-style: lower-latin;">
                        <li>
                            Hasil usaha yang dibagikan paling sedikit terdiri atas: bagian milik bersama masyarakat Desa;
                            dan bagian Desa.
                        </li>
                        <li>
                            Besaran masing-masing bagian dihitung berdasarkan persentase penyertaan modal dan dituangkan
                            dalamanggaran dasar.
                        </li>
                    </ol>
                </li>
                <li>
                    Adapun nilai/alokasi pembagiannya adalah sebagai berukut:
                    <ol style="list-style: lower-latin;">
                        <li>
                            <div>Alokasi laba Bagian Desa;</div>
                            <ul>
                                <li style="list-style: none; margin-left: -20px;">
                                    <table cellspacing="0" cellpadding="0">
                                        <tr>
                                            <td class="b" colspan="3" align="center">Desa</td>
                                            <td class="b" align="center">s/d Tahun {{ $tahun - 2 }}</td>
                                            <td class="b" align="center">Tahun {{ $tahun - 1 }}</td>
                                            <td class="b" align="center">s/d Tahun {{ $tahun - 1 }}</td>
                                        </tr>

                                        @foreach ($kec->desa as $desa)
                                            @php
                                                $laba = $rekap_pades[$desa->kode_desa];
                                                $laba_th_lalu = $laba['sampai_tahun_lalu'];
                                                $laba_th_ini = $tgl_kondisi >= $tgl_mad ? $laba['tahun_terakhir'] : 0;
                                            @endphp

                                            <tr>
                                                <td>{{ $loop->iteration }}.</td>
                                                <td>{{ $desa->sebutan_desa->sebutan_desa }} {{ $desa->nama_desa }}</td>
                                                <td>:</td>
                                                <td width="70" align="right">{{ number_format($laba_th_lalu, 2) }}
                                                </td>
                                                <td width="70" align="right">{{ number_format($laba_th_ini, 2) }}
                                                </td>
                                                <td width="70" align="right">
                                                    {{ number_format($laba_th_ini + $laba_th_lalu, 2) }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </table>
                                </li>
                            </ul>
                        </li>
                        <li>
                            Bagian milik bersama masyarakat Desa digunakan untuk:
                            <ol>
                                <li>
                                    Kegiatan sosial kemasyarakatan dan bantuan rumah tangga miskin
                                    <ul style="list-style: lower-alpha">
                                        <li>
                                            Pembagian laba s/d Tahun {{ $tahun - 2 }} Rp.
                                            {{ number_format($calk[0]['th_lalu'], 2) }}
                                        </li>
                                        <li>
                                            Ditambah dari pembagian laba Tahun {{ $tahun - 1 }} Rp.
                                            {{ number_format($calk[0]['th_ini'], 2) }}
                                        </li>
                                    </ul>
                                </li>
                                <li>
                                    Pengembangan kapasitas kelompok simpan pinjam perempuan/usaha ekonomi produktif
                                    <ul style="list-style: lower-alpha">
                                        <li>
                                            Pembagian laba s/d Tahun {{ $tahun - 2 }} Rp.
                                            {{ number_format($calk[1]['th_lalu'], 2) }}
                                        </li>
                                        <li>
                                            Ditambah dari pembagian laba Tahun {{ $tahun - 1 }} Rp.
                                            {{ number_format($calk[1]['th_ini'], 2) }}
                                        </li>
                                    </ul>
                                </li>
                                <li>
                                    Pelatihan masyarakat, dan kelompok pemanfaat umum
                                    <ul style="list-style: lower-alpha">
                                        <li>
                                            Pembagian laba s/d Tahun {{ $tahun - 2 }} Rp.
                                            {{ number_format($calk[2]['th_lalu'], 2) }}
                                        </li>
                                        <li>
                                            Ditambah dari pembagian laba Tahun {{ $tahun - 1 }} Rp.
                                            {{ number_format($calk[2]['th_ini'], 2) }}
                                        </li>
                                    </ul>
                                </li>
                            </ol>
                        </li>
                        <li>
                            @php
                                $laba_ditahan_sd_tahun_lalu =
                                    floatval($calk[3]['th_lalu'] ?? 0) +
                                    floatval($calk[4]['th_lalu'] ?? 0) +
                                    floatval($calk[5]['th_lalu'] ?? 0);
                                $laba_ditahan_tahun_terakhir =
                                    floatval($calk[3]['th_ini'] ?? 0) +
                                    floatval($calk[4]['th_ini'] ?? 0) +
                                    floatval($calk[5]['th_ini'] ?? 0);
                            @endphp
                            <div>Laba Ditahan s.d. Tahun {{ $tahun - 1 }}</div>
                            <ol>
                                <li>
                                    Laba ditahan s.d tahun {{ $tahun - 2 }} Rp.
                                    {{ number_format($laba_ditahan_sd_tahun_lalu, 2) }}
                                </li>
                                <li>
                                    Laba ditahan dari pembagian laba tahun {{ $tahun - 1 }} Rp.
                                    {{ number_format($laba_ditahan_tahun_terakhir, 2) }}
                                </li>
                            </ol>
                        </li>
                    </ol>
                </li>
            </ol>
        </li>

        @if ($keterangan)
            <li style="margin-top: 12px;">
                <div style="text-transform: uppercase;">
                    Lain Lain
                </div>
                <div style="text-align: justify">
                    {!! $keterangan->catatan !!}.
                </div>
            </li>
        @endif

        <li style="margin-top: 12px;">
            <table border="0" width="100%" cellspacing="0" cellpadding="0" style="font-size: 11px;">
                <tr>
                    <td align="justify">
                        <div style="text-transform: uppercase;">
                            Penutup
                        </div>
                        <div style="text-align: justify">
                            Laporan Keuangan {{ $kec->nama_lembaga_sort }} ini disajikan dengan berpedoman pada Keputusan
                            Kementerian Desa Nomor 136/2022 Tentang Panduan Penyusunan Pelaporan Bumdes. Dimana yang
                            dimaksud Bumdes yang dimaksud dalam Keputusan Kementerian Desa adalah meliputi Bumdes, Bumdesma
                            dan Bumdesma Lkd. Catatan atas Laporan Keuangan (CaLK) ini merupakan bagian tidak terpisahkan
                            dari Laporan Keuangan Badan Usaha Milik Desa Bersama {{ $kec->nama_lembaga_sort }} untuk
                            Laporan Operasi {{ $nama_tgl }}. Selanjutnya Catatan atas Laporan Keuangan ini diharapkan
                            untuk dapat berguna bagi pihak-pihak yang berkepentingan (stakeholders) serta memenuhi
                            prinsip-prinsip transparansi, akuntabilitas, pertanggungjawaban, independensi, dan fairness
                            dalam pengelolaan keuangan {{ $kec->nama_lembaga_sort }}.
                        </div>

                        <table border="0" width="100%" cellspacing="0" cellpadding="0" style="font-size: 11px;"
                            class="p">
                            <tr>
                                <td>
                                    <div style="margin-top: 16px;"></div>
                                    {!! $tanda_tangan !!}
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </li>
    </ol>
@endsection
