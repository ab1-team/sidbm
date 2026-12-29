@php
    $t_awal = 0;
    $t_mutasi = 0;
    $t_akhir = 0;
@endphp
@extends('pelaporan.layout.base')

@section('content')
    <table border="0" width="100%" cellspacing="0" cellpadding="0" style="font-size: 11px;">
        <tr>
            <td colspan="5" align="center">
                <div style="font-size: 18px;">
                    <b>LAPORAN PERUBAHAN MODAL</b>
                </div>
                <div style="font-size: 16px;">
                    <b>{{ strtoupper($sub_judul) }}</b>
                </div>
            </td>
        </tr>
        <tr>
            <td colspan="5" height="5"></td>
        </tr>

    </table>

    <table width="100%" cellspacing="0" cellpadding="0" style="font-size: 11px;">
        <tr style="background: rgb(232, 232, 232)">
            <th class="l t" width="5%" height="20">No</th>
            <th class="l t" width="43%">Rekening Modal</th>
            <th class="l r t" width="17%">Saldo Awal</th>
            <th class="l r t" width="17%">Mutasi</th>
            <th class="l r t" width="18%">Saldo Akhir</th>
        </tr>

        @foreach ($rekening as $rek)
            @php
                if ($rek->kode_akun == '3.2.02.01') {
                    $saldo_awal = 0;
                    $mutasi = $laba_rugi;
                    $saldo_akhir = $mutasi;
                } else {
                    $saldo_awal = $keuangan->komSaldoAwal($rek);
                    $mutasi_rek = $mutasi_saldo[$rek->kode_akun] ?? ['debit' => 0, 'kredit' => 0];
                    $mutasi = $mutasi_rek['kredit'] - $mutasi_rek['debit'];
                    $saldo_akhir = $saldo_awal + $mutasi;
                }

                $t_awal += $saldo_awal;
                $t_mutasi += $mutasi;
                $t_akhir += $saldo_akhir;
            @endphp
            <tr>
                <td class="l t" align="center">{{ $loop->iteration }}</td>
                <td class="l t">{{ $rek->nama_akun }}</td>
                <td class="l t r" align="right">{{ number_format($saldo_awal, 2) }}</td>
                <td class="l t r" align="right">{{ number_format($mutasi, 2) }}</td>
                <td class="l t r" align="right">{{ number_format($saldo_akhir, 2) }}</td>
            </tr>
        @endforeach

        <tr>
            <td class="l t b" colspan="2" height="15">&nbsp;</td>
            <td class="l t b r" align="right">{{ number_format($t_awal, 2) }}</td>
            <td class="l t b r" align="right">{{ number_format($t_mutasi, 2) }}</td>
            <td class="l t b r" align="right">{{ number_format($t_akhir, 2) }}</td>
        </tr>

        <tr>
            <td colspan="5">
                <div style="margin-top: 16px;"></div>
                {!! $tanda_tangan !!}
            </td>
        </tr>
    </table>
@endsection
