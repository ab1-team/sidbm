@php
    use App\Utils\Tanggal;

    $title_form = [
        4 => 'Penambahan Modal DBM',
        5 => 'Penambahan Investasi Usaha',
        6 => 'Pendirian Unit Usaha',
    ];

    $saldo_alokasi = $saldo_alokasi ?? [];
    $rekening = collect($rekening ?? []);
    $rekening_alokasi = $rekening->filter(function ($rek) {
        return str_starts_with($rek->kode_akun, '2.1.04');
    })->values();
    $rekening_bagian_desa = $rekening->filter(function ($rek) {
        return str_starts_with($rek->kode_akun, '2.1.05');
    })->values();

    $jumlah_alokasi = 0;
    $jumlah_laba_ditahan = 0;
    $total = 0;
@endphp

@extends('pelaporan.layout.base')

@section('content')
    <table border="0" width="100%" cellspacing="0" cellpadding="0" style="font-size: 11px;">
        <tr>
            <td align="center">
                <div style="font-size: 18px;">
                    <b>ALOKASI PEMBAGIAN LABA USAHA</b>
                </div>
                <div style="font-size: 16px;">
                    <b>{{ strtoupper($sub_judul) }}</b>
                </div>
            </td>
        </tr>
    </table>

    <table border="0" width="100%" cellspacing="0" cellpadding="0" style="font-size: 11px;">
        <tr style="background: rgb(232, 232, 232); font-weight: bold; font-size: 12px;">
            <td height="20">
                <b>Laba/Rugi Tahun {{ $tahun - 1 }}</b>
            </td>
            <td align="right">
                <b>Rp. {{ number_format($surplus, 2) }}</b>
            </td>
        </tr>
        <tr style="background: rgb(74, 74, 74); color: #fff;">
            <td colspan="2" height="20">
                <b>Alokasi Laba Usaha</b>
            </td>
        </tr>
        @foreach ($rekening_alokasi as $rek)
            @php
                $nominal_alokasi = floatval($saldo_alokasi[$rek->kode_akun] ?? 0);
                $jumlah_alokasi += $nominal_alokasi;
                $total += $nominal_alokasi;
                $bg = $loop->iteration % 2 == 0 ? 'rgb(255, 255, 255)' : 'rgb(230, 230, 230)';
            @endphp
            <tr style="background: {{ $bg }}">
                <td>{{ $rek->nama_akun }}</td>
                <td align="right">
                    Rp. {{ number_format($nominal_alokasi, 2) }}
                </td>
            </tr>
        @endforeach
        <tr style="background: rgb(150, 150, 150); font-weight: bold;">
            <td height="15">
                <b>Jumlah</b>
            </td>
            <td align="right">
                <b>Rp. {{ number_format($jumlah_alokasi, 2) }}</b>
            </td>
        </tr>

        <tr>
            <td colspan="2" height="2"></td>
        </tr>

        @if ($rekening_bagian_desa->isNotEmpty())
            <tr style="background: rgb(74, 74, 74); color: #fff;">
                <td colspan="2" height="20">
                    <b>Laba Bagian Desa</b>
                </td>
            </tr>
            @foreach ($rekening_bagian_desa as $rek)
                @php
                    $nominal_desa = floatval($saldo_alokasi[$rek->kode_akun] ?? 0);
                    $total += $nominal_desa;
                    $bg = $loop->iteration % 2 == 0 ? 'rgb(255, 255, 255)' : 'rgb(230, 230, 230)';
                @endphp
                <tr style="background: {{ $bg }}">
                    <td>{{ $rek->nama_akun }}</td>
                    <td align="right">
                        Rp. {{ number_format($nominal_desa, 2) }}
                    </td>
                </tr>
            @endforeach

            <tr>
                <td colspan="2" height="2"></td>
            </tr>
        @endif

        <tr style="background: rgb(150, 150, 150); font-weight: bold;">
            <td colspan="2">LABA DITAHAN</td>
        </tr>

        @foreach ($saldo_calk as $saldo)
            @if (substr($saldo->id, -1) > 3)
                @php
                    $nominal_ditahan = floatval($saldo->kredit);
                    $jumlah_laba_ditahan += $nominal_ditahan;
                    $total += $nominal_ditahan;
                    $bg = $loop->iteration % 2 == 0 ? 'rgb(255, 255, 255)' : 'rgb(230, 230, 230)';
                @endphp
                <tr style="background: {{ $bg }}">
                    <td>{{ $title_form[substr($saldo->id, -1)] }}</td>
                    <td align="right">
                        Rp. {{ number_format($nominal_ditahan, 2) }}
                    </td>
                </tr>
            @endif
        @endforeach

        <tr style="background: rgb(150, 150, 150); font-weight: bold;">
            <td height="15">
                <b>Jumlah</b>
            </td>
            <td align="right">
                <b>Rp. {{ number_format($jumlah_laba_ditahan, 2) }}</b>
            </td>
        </tr>


        <tr>
            <td colspan="2" style="padding: 0px !important;">
                <table class="p" border="0" width="100%" cellspacing="0" cellpadding="0"
                    style="font-size: 11px;">
                    <tr style="background: rgb(74, 74, 74); color: #fff;">
                        <td align="center" height="20">
                            <b>Total Alokasi Laba Usaha</b>
                        </td>
                        <td align="right">
                            <b>Rp. {{ number_format($total, 2) }}</b>
                        </td>
                    </tr>
                </table>

                <div style="margin-top: 16px;"></div>
                {!! $tanda_tangan !!}
            </td>
        </tr>
    </table>
@endsection
