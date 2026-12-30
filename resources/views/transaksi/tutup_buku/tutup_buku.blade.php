@php
    use App\Utils\Tanggal;

    $title_form = [
        1 => 'Kegiatan sosial kemasyarakatan dan bantuan RTM',
        2 => 'Pengembangan kapasitas kelompok SPP/UEP',
        3 => 'Pelatihan masyarakat, dan kelompok pemanfaat umum',
        4 => 'Penambahan Modal DBM',
        5 => 'Penambahan Investasi Usaha',
        6 => 'Pendirian Unit Usaha',
    ];
@endphp

@extends('layouts.base')

@section('content')
    <style>
        .swal2-popup.swal2-modal.swal2-show {
            margin-bottom: 62px;
        }

        .swal2-actions {
            z-index: 0 !important;
        }
    </style>

    <div class="card">
        <div class="card-body">
            @if ($success)
                <div class="alert alert-success alert-dismissible text-white fade show" role="alert">
                    <span class="alert-icon align-middle">
                        <span class="material-icons text-md">
                            thumb_up_off_alt
                        </span>
                    </span>
                    <span class="alert-text">
                        <strong>Tutup Buku Tahun {{ $tahun }}</strong> berhasil.
                        Anda dapat melanjutkan proses pembagian laba di lain hari,
                        klik <a href="/transaksi/tutup_buku" class="fw-bold text-white">Disini</a>
                        untuk kembali.
                    </span>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            @endif
            <h4 class="font-weight-normal mt-3">
                <div class="row">
                    <span class="col-sm-6">Laba/Rugi Tahun {{ Tanggal::tahun($tgl_kondisi) }}</span>
                    <span class="col-sm-6 text-end">Rp. {{ number_format($surplus, 2) }}</span>
                </div>
            </h4>

            <form action="/transaksi/simpan_laba" method="post" id="SimpanAlokasiLaba">
                @csrf

                <input type="hidden" name="tgl_kondisi" id="tgl_kondisi" value="{{ $tgl_kondisi }}">
                <input type="hidden" name="tgl_mad" id="tgl_mad">
                <div class="row">
                    <input type="hidden" name="surplus" id="surplus" value="{{ $surplus }}">
                    <div class="card">
                        <div class="card-body p-3">
                            <h4 class="font-weight-normal">
                                Alokasi Laba Usaha
                            </h4>

                            @foreach ($rekening as $rek)
                                @php
                                    $kode_id = str_replace('.', '_', $rek->kode_akun);
                                    $is_bagian_desa = $akun_bagian_desa && $akun_bagian_desa->kode_akun === $rek->kode_akun;
                                @endphp
                                <div class="table-responsive mb-3">
                                    <table class="table table-striped midle">
                                        <thead class="bg-dark text-white">
                                            <tr>
                                                <th width="50%">
                                                    <span class="text-sm">
                                                        {{ $rek->nama_akun }}
                                                    </span>
                                                </th>
                                                <th width="50%">
                                                    <div class="d-flex justify-content-between">
                                                        <span class="text-sm">Jumlah</span>
                                                        <span class="text-sm">
                                                            Rp. <span data-id="total_{{ $kode_id }}">0,00</span>
                                                        </span>
                                                    </div>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @if ($is_bagian_desa)
                                                @foreach ($desa as $d)
                                                    <tr>
                                                        <td>
                                                            Bagian {{ $d->sebutan_desa->sebutan_desa }}
                                                            {{ $d->nama_desa }}
                                                        </td>
                                                        <td>
                                                            <div class="input-group input-group-outline my-0">
                                                                <input type="text" name="desa[{{ $d->kd_desa }}]"
                                                                    id="{{ $d->kd_desa }}"
                                                                    class="form-control form-control-sm bagian-desa nominal text-end"
                                                                    data-target="total_{{ $kode_id }}">
                                                            </div>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            @else
                                                <tr>
                                                    <td>
                                                        {{ $rek->nama_akun }}
                                                    </td>
                                                    <td>
                                                        <div class="input-group input-group-outline my-0">
                                                            <input type="text"
                                                                name="alokasi[{{ $rek->kode_akun }}]"
                                                                id="alokasi_{{ $kode_id }}"
                                                                class="form-control form-control-sm alokasi-akun nominal text-end"
                                                                data-kode="{{ $rek->kode_akun }}"
                                                                data-target="total_{{ $kode_id }}">
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endif
                                        </tbody>
                                    </table>
                                </div>
                            @endforeach

                            <div class="table-responsive mb-3">
                                <table class="table table-striped midle">
                                    <thead class="bg-dark text-white">
                                        <tr>
                                            <th width="50%">
                                                <span class="text-sm">Laba Ditahan</span>
                                            </th>
                                            <th width="50%">
                                                <div class="d-flex justify-content-between">
                                                    <span class="text-sm">Jumlah</span>
                                                    <span class="text-sm">
                                                        Rp. <span data-id="total_laba_ditahan">
                                                            {{ number_format($surplus, 2) }}
                                                        </span>
                                                    </span>
                                                </div>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <input type="hidden" name="laba_ditahan" id="laba_ditahan"
                                            class="form-control form-control-sm text-end" value="{{ $surplus }}">
                                        @foreach ($kec->saldo as $saldo)
                                            @if (substr($saldo->id, -1) > 3)
                                                @php
                                                    $value = 0;
                                                    $readonly = false;
                                                    if (substr($saldo->id, -1) == 4) {
                                                        $value = $surplus;
                                                        $readonly = true;
                                                    }
                                                @endphp
                                                <tr>
                                                    <td>{{ $title_form[substr($saldo->id, -1)] }}</td>
                                                    <td>
                                                        <div class="input-group input-group-outline my-0">
                                                            <input type="text"
                                                                name="laba_ditahan[{{ substr($saldo->id, -1) }}]"
                                                                id="{{ substr($saldo->id, -1) }}"
                                                                class="form-control {{ $readonly ? '' : 'nominal' }} laba_ditahan form-control-sm text-end"
                                                                value="{{ number_format($value, 2) }}"
                                                                {{ $readonly ? 'readonly' : '' }}>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endif
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div class="d-flex justify-content-end">
                                <a href="/transaksi/tutup_buku" class="btn btn-warning btn-sm">
                                    Batal
                                </a>
                                <button type="button" id="btnSimpanLaba" class="btn btn-github btn-sm ms-2">
                                    Simpan Alokasi Laba
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection

@section('script')
    <script>
        $(".nominal").maskMoney({
            allowNegative: true
        });

        var formatter = new Intl.NumberFormat('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })

        function parseNominal(value) {
            if (value == '' || value == null) {
                return 0;
            }
            value = String(value).split(',').join('');
            value = value.split('.00').join('');
            return parseFloat(value) || 0;
        }

        function hitungAlokasiLaba() {
            var total = 0;
            var total_per_akun = {};

            $('.alokasi-akun, .bagian-desa').each(function() {
                var nilai = parseNominal($(this).val());
                var target = $(this).data('target');
                total += nilai;
                total_per_akun[target] = (total_per_akun[target] || 0) + nilai;
            });

            $.each(total_per_akun, function(target, nilai) {
                $('[data-id="' + target + '"]').html(formatter.format(nilai));
            });

            var surplus = parseFloat($('#surplus').val()) || 0;
            $('#laba_ditahan').val(surplus - total);
            $('[data-id=total_laba_ditahan]').html(formatter.format(surplus - total));
            $('#4').val(formatter.format(surplus - total));
        }

        $(document).on('change keyup', '.alokasi-akun, .bagian-desa', function(e) {
            hitungAlokasiLaba();
        });

        $(document).on('change', '.laba_ditahan:not(#4)', function() {
            var total = 0;
            $('.laba_ditahan').map(function() {
                if ($(this).attr('id') > 4) {
                    var value = $(this).val()
                    if (value == '') {
                        value = 0
                    } else {
                        value = value.split(',').join('')
                        value = value.split('.00').join('')
                    }

                    value = parseFloat(value)
                    total += value
                }
            })

            var laba_ditahan = $('#laba_ditahan').val()
            $('#4').val(formatter.format(laba_ditahan - total))
        })

        $(document).on('click', '#btnSimpanLaba', function(e) {
            e.preventDefault()

            Swal.fire({
                title: 'Masukkan Tanggal MAD',
                html: `<div class="input-group input-group-static"><input autocomplete="off" type="text" name="tanggal" id="tanggal" class="form-control date" value="{{ date('d/m/Y') }}"></div>`,
                showDenyButton: true,
                confirmButtonText: "Simpan",
                denyButtonText: "Batal",
                stopKeydownPropagation: false
            }).then((result) => {
                if (result.isConfirmed) {
                    $('#tgl_mad').val($('#tanggal').val())

                    var loading = Swal.fire({
                        title: "Mohon Menunggu..",
                        html: "Menyimpan Alokasi Pembagian Laba",
                        timerProgressBar: true,
                        allowOutsideClick: false,
                        didOpen: () => {
                            Swal.showLoading();
                        }
                    })

                    var form = $('#SimpanAlokasiLaba')
                    $.ajax({
                        type: form.attr('method'),
                        url: form.attr('action'),
                        data: form.serialize(),
                        success: function(result) {
                            loading.close()

                            if (result.success) {
                                Swal.fire('Selamat', result.msg, 'success').then(() => {
                                    window.location.href = '/transaksi/tutup_buku'
                                })
                            }
                        }
                    })
                }
            });

            flatpickr("#tanggal", {
                dateFormat: "d/m/Y",
                static: true
            })
        })
    </script>
@endsection
