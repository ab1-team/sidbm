@php
    $Class = 'col-12 mb-4';
    if (in_array('jurnal_umum.detail_transaksi', Session::get('tombol'))) {
        $Class = 'col-lg-9 mb-4';
    }
@endphp

@extends('layouts.base')

@section('content')
    <div class="row">
        <div class="{{ $Class }}">
            <div class="card">
                <div class="card-body py-2">
                    <form action="/transaksi" method="post" id="FormTransaksi">
                        @csrf

                        <div class="row">
                            <div class="col-sm-6">
                                <div class="input-group input-group-static my-3">
                                    <label for="tgl_transaksi">Tgl Transaksi</label>
                                    <input autocomplete="off" type="text" name="tgl_transaksi" id="tgl_transaksi"
                                        class="form-control date" value="{{ date('d/m/Y') }}">
                                    <small class="text-danger" id="msg_tgl_transaksi"></small>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="my-2">
                                    <label class="form-label" for="jenis_transaksi">Jenis Transaksi</label>
                                    <select class="form-control" name="jenis_transaksi" id="jenis_transaksi">
                                        <option value="">-- Pilih Jenis Transaksi --</option>
                                        @foreach ($jenis_transaksi as $jt)
                                            <option value="{{ $jt->id }}">
                                                {{ $jt->nama_jt }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <small class="text-danger" id="msg_jenis_transaksi"></small>
                                </div>
                            </div>
                        </div>
                        <div class="row" id="kd_rekening">
                            <div class="col-sm-6">
                                <div class="my-2">
                                    <label class="form-label" for="sumber_dana">Sumber Dana</label>
                                    <select class="form-control" name="sumber_dana" id="sumber_dana">
                                        <option value="">-- Sumber Dana --</option>
                                    </select>
                                    <small class="text-danger" id="msg_sumber_dana"></small>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="my-2">
                                    <label class="form-label" for="disimpan_ke">Disimpan Ke</label>
                                    <select class="form-control" name="disimpan_ke" id="disimpan_ke">
                                        <option value="">-- Disimpan Ke --</option>
                                    </select>
                                    <small class="text-danger" id="msg_disimpan_ke"></small>
                                </div>
                            </div>
                        </div>
                        <div class="row" id="form_nominal">
                            <div class="col-sm-12">
                                <div class="input-group input-group-static my-3">
                                    <label for="keterangan">Keterangan</label>
                                    <input autocomplete="off" type="text" name="keterangan" id="keterangan"
                                        class="form-control">
                                    <small class="text-danger" id="msg_keterangan"></small>
                                </div>
                            </div>
                            <div class="col-sm-12">
                                <div class="input-group input-group-static my-3">
                                    <label for="nominal">Nominal Rp.</label>
                                    <input autocomplete="off" type="text" name="nominal" id="nominal"
                                        class="form-control">
                                    <small class="text-danger" id="msg_nominal"></small>
                                </div>
                            </div>
                        </div>
                    </form>

                    @if (in_array('jurnal_umum.simpan_transaksi', Session::get('tombol')))
                        <div class="d-flex justify-content-end">
                            <button type="button" id="SimpanTransaksi" class="btn btn-sm btn-github">
                                Simpan Transaksi
                            </button>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        @if (in_array('jurnal_umum.detail_transaksi', Session::get('tombol')))
            <div class="col-lg-3 mb-4">
                <div class="card">
                    <div class="card-body p-3 pb-0">
                        <div class="d-flex justify-content-between">
                            <div class="text-sm">Saldo:</div>
                            <div class="text-sm fw-bold">
                                Rp. <span id="saldo">0.00</span>
                            </div>
                        </div>

                        <hr class="horizontal dark">
                        <div class="text-sm fw-bold text-center">Cetak Buku Bantu</div>
                        <hr class="horizontal dark mb-0">

                        <div class="row">
                            <div class="col-12">
                                <div class="my-2">
                                    <label class="form-label" for="tahun">Tahunan</label>
                                    <select class="form-control" name="tahun" id="tahun">
                                        @php
                                            $tgl_pakai = $kec->tgl_pakai;
                                            $th_pakai = explode('-', $tgl_pakai)[0];
                                        @endphp
                                        @for ($i = $th_pakai; $i <= date('Y'); $i++)
                                            <option value="{{ $i }}" {{ date('Y') == $i ? 'selected' : '' }}>
                                                {{ $i }}</option>
                                        @endfor
                                    </select>
                                    <small class="text-danger" id="msg_tahun"></small>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="my-2">
                                    <label class="form-label" for="bulan">Bulanan</label>
                                    <select class="form-control" name="bulan" id="bulan">
                                        <option value="">--</option>
                                        <option {{ date('m') == '01' ? 'selected' : '' }} value="01">01. JANUARI
                                        </option>
                                        <option {{ date('m') == '02' ? 'selected' : '' }} value="02">02. FEBRUARI
                                        </option>
                                        <option {{ date('m') == '03' ? 'selected' : '' }} value="03">03. MARET</option>
                                        <option {{ date('m') == '04' ? 'selected' : '' }} value="04">04. APRIL
                                        </option>
                                        <option {{ date('m') == '05' ? 'selected' : '' }} value="05">05. MEI</option>
                                        <option {{ date('m') == '06' ? 'selected' : '' }} value="06">06. JUNI</option>
                                        <option {{ date('m') == '07' ? 'selected' : '' }} value="07">07. JULI</option>
                                        <option {{ date('m') == '08' ? 'selected' : '' }} value="08">08. AGUSTUS
                                        </option>
                                        <option {{ date('m') == '09' ? 'selected' : '' }} value="09">09. SEPTEMBER
                                        </option>
                                        <option {{ date('m') == '10' ? 'selected' : '' }} value="10">10. OKTOBER
                                        </option>
                                        <option {{ date('m') == '11' ? 'selected' : '' }} value="11">11. NOVEMBER
                                        </option>
                                        <option {{ date('m') == '12' ? 'selected' : '' }} value="12">12. DESEMBER
                                        </option>
                                    </select>
                                    <small class="text-danger" id="msg_bulan"></small>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="my-2">
                                    <label class="form-label" for="tanggal">Tanggal</label>
                                    <select class="form-control" name="tanggal" id="tanggal">
                                        <option value="">--</option>
                                        @for ($j = 1; $j <= 31; $j++)
                                            @php $no=str_pad($j, 2, "0" , STR_PAD_LEFT) @endphp
                                            <option value="{{ $no }}">{{ $no }}</option>
                                        @endfor
                                    </select>
                                    <small class="text-danger" id="msg_tanggal"></small>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end">
                            <button type="button" id="BtndetailTransaksi" class="btn btn-sm btn-success">
                                Detail Transaksi
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>

    <div id="notifikasi"></div>

    <div class="modal fade" id="detailTransaksi" tabindex="-1" aria-labelledby="detailTransaksiLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-fullscreen modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h1 class="modal-title fs-5" id="detailTransaksiLabel">

                    </h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="LayoutdetailTransaksi"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" id="BtnCetakBuktiTransaksi" class="btn btn-sm btn-info">
                        Cetak Bukti Transaksi
                    </button>
                    <button type="button" class="btn btn-danger btn-sm" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="CetakBuktiTransaksi" tabindex="-1" aria-labelledby="CetakBuktiTransaksiLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-fullscreen modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h1 class="modal-title fs-5" id="CetakBuktiTransaksiLabel">

                    </h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="LayoutCetakBuktiTransaksi"></div>
                </div>
                <div class="modal-footer">
                    @if (in_array('jurnal_umum.cetak_bukti_transaksi', Session::get('tombol')))
                        <button type="button" id="BtnCetak" class="btn btn-sm btn-info">
                            Print
                        </button>
                    @endif
                    <button type="button" id="BtnCetakBuktiTransaksi" class="btn btn-danger btn-sm">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <form action="/transaksi/reversal" method="post" id="formReversal">
        @csrf

        <input type="hidden" name="rev_idt" id="rev_idt">
        <input type="hidden" name="rev_idtp" id="rev_idtp">
        <input type="hidden" name="rev_id_pinj" id="rev_id_pinj">
    </form>

    <form action="/transaksi/hapus" method="post" id="formHapus">
        @csrf

        <input type="hidden" name="del_idt" id="del_idt">
        <input type="hidden" name="del_idtp" id="del_idtp">
        <input type="hidden" name="del_id_pinj" id="del_id_pinj">
    </form>

    <input type="hidden" name="saldo_trx" id="saldo_trx">
@endsection

@section('script')
    <script>
        var formatter = new Intl.NumberFormat('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })

        var jenis_transaksi = new Choices($('#jenis_transaksi')[0], {
            shouldSort: false,
            fuseOptions: {
                threshold: 0.1,
                distance: 1000
            }
        })
        var sumber = new Choices($('#sumber_dana')[0], {
            shouldSort: false,
            fuseOptions: {
                threshold: 0.1,
                distance: 1000
            }
        })
        var simpan = new Choices($('#disimpan_ke')[0], {
            shouldSort: false,
            fuseOptions: {
                threshold: 0.1,
                distance: 1000
            }
        })
        var selectTahun = new Choices($('select#tahun')[0], {
            shouldSort: false,
            fuseOptions: {
                threshold: 0.1,
                distance: 1000
            }
        })
        var selectBulan = new Choices($('select#bulan')[0], {
            shouldSort: false,
            fuseOptions: {
                threshold: 0.1,
                distance: 1000
            }
        })
        new Choices($('select#tanggal')[0], {
            shouldSort: false,
            fuseOptions: {
                threshold: 0.1,
                distance: 1000
            }
        })

        $(".date").flatpickr({
            dateFormat: "d/m/Y"
        })

        $("#nominal").maskMoney({
            allowNegative: true
        });

        $(document).on('change', '#jenis_transaksi', function(e) {
            e.preventDefault()

            var tgl_transaksi = $('#tgl_transaksi').val().split('/')
            var tahun = tgl_transaksi[2];
            var bulan = tgl_transaksi[1];
            var hari = tgl_transaksi[0];

            if ($(this).val().length > 0) {
                $.get('/transaksi/ambil_rekening/' + $(this).val() + '?tahun=' + tahun + '&bulan=' + bulan,
                    function(result) {
                        $('#kd_rekening').html(result)
                    })
            }
        })

        $(document).on('change', '#tgl_transaksi', function(e) {
            e.preventDefault()

            var tgl_transaksi = $(this).val().split('/')
            var tahun = tgl_transaksi[2];
            var bulan = tgl_transaksi[1];
            var hari = tgl_transaksi[0];

            selectTahun.setChoiceByValue(tahun)
            selectBulan.setChoiceByValue(bulan)

            if ($('#sumber_dana').val() != '') {
                var sumber_dana = $('#sumber_dana').val();
                var tgl_transaksi = $(this).val().split('/')

                setSaldo(sumber_dana, tgl_transaksi)
            }
        })

        $(document).on('change', '#sumber_dana', function(e) {
            e.preventDefault()
            var sumber_dana = $(this).val()

            if (sumber_dana == '1.2.02.01') {
                simpan.setChoiceByValue('5.1.07.08')
            }

            if (sumber_dana == '1.2.02.02') {
                simpan.setChoiceByValue('5.1.07.09')
            }

            if (sumber_dana == '1.2.02.03') {
                simpan.setChoiceByValue('5.1.07.10')
            }

            if (sumber_dana == '1.2.04.01') {
                simpan.setChoiceByValue('5.1.07.11')
            }

            if (sumber_dana == '1.2.04.02') {
                simpan.setChoiceByValue('5.1.07.12')
            }

            if (sumber_dana == '1.2.04.03') {
                simpan.setChoiceByValue('5.1.07.13')
            }

            if (sumber_dana == '1.2.04.04') {
                simpan.setChoiceByValue('5.1.07.14')
            }

            var tgl_transaksi = $('#tgl_transaksi').val().split('/')

            setSaldo(sumber_dana, tgl_transaksi)
        })

        var value_disimpan_ke = ''
        $(document).on('change', '#sumber_dana,#disimpan_ke', function(e) {
            e.preventDefault()

            var tgl_transaksi = $('#tgl_transaksi').val()
            var jenis_transaksi = $('#jenis_transaksi').val()
            var sumber_dana = $('#sumber_dana').val()
            var disimpan_ke = $('#disimpan_ke').val()

            if (sumber_dana == disimpan_ke) {
                simpan.setChoiceByValue(value_disimpan_ke)

                Toastr('warning', 'Kode Akun tidak boleh sama')
                return false
            } else {
                value_disimpan_ke = disimpan_ke
            }

            $.get('/transaksi/form_nominal/', {
                jenis_transaksi,
                sumber_dana,
                disimpan_ke,
                tgl_transaksi
            }, function(result) {
                $('#form_nominal').html(result)
            })
        })

        $(document).on('change', '#harga_satuan,#jumlah', function(e) {
            var harga = $('#harga_satuan').val()
            var jumlah = ($('#jumlah').val()) ? $('#jumlah').val() : 0

            if (harga == '') {
                harga = 0
            } else {
                harga = parseInt(harga.split(',').join('').split('.00').join(''))
            }

            var harga_perolehan = harga * jumlah
            $('#harga_perolehan').val(formatter.format(harga_perolehan))
        })

        $(document).on('click', '#SimpanTransaksi', function(e) {
            e.preventDefault()
            $('small').html('')
            $('#notifikasi').html('')

            var nominal = $('#nominal').val()

            if (!nominal) {
                nominal = $('#harga_perolehan').val()
            }

            // Form hapus inventaris tidak punya #nominal/#harga_perolehan —
            // gunakan #harga_jual (sisi kas dari penjualan) atau #nilai_buku
            // (nilai buku yang dihapus/dijual) sebagai nominal.
            var isInventaris = $('#nama_barang').length > 0
            if (isInventaris && !nominal) {
                nominal = $('#harga_jual').val() || $('#_nilai_buku').val()
            }

            if (nominal) {
                // Strip thousand separator + whitespace; maskMoney bisa
                // format sebagai "-100.00" atau "-100,000.00" tergantung locale.
                var cleaned = String(nominal).replace(/[\s,]/g, '')
                nominal = parseFloat(cleaned)
                if (isNaN(nominal)) {
                    nominal = 0
                }
            } else {
                nominal = 0
            }

            if (nominal == 0) {
                Swal.fire('Error', 'Nominal transaksi tidak boleh nol', 'error')
                return false
            }

            var sumber_dana = $('#sumber_dana').val()
            var saldo_rek = parseFloat(String($('#saldo_trx').val() || '').replace(/[\s,]/g, ''))
            if (isNaN(saldo_rek)) {
                saldo_rek = 0
            }

            // Bulatkan ke 2 desimal (sen) sebelum perbandingan: saldo berasal
            // dari SUM kolom varchar di tabel saldo sehingga muncul float
            // artifact (mis. 8596179178.05 - 8585204178.05 = 10974999.999999046
            // padahal tampil Rp 10.975.000,00). Tanpa ini nominal == saldo ditolak.
            nominal = Math.round(nominal * 100) / 100
            saldo_rek = Math.round(saldo_rek * 100) / 100

            // Akun lev1=1 (aset): debit-natural. Saldo natural = debit - kredit
            // sudah benar merepresentasikan sisa aset. Tidak perlu flip.
            //
            // Akun lev1 ∈ {2, 3, 4} (kewajiban/ekuitas/pendapatan): kredit-normal.
            // Saat jadi "sumber dana" di jurnal kas, sisi kredit bertambah —
            // bukan berkurang. Cek `saldo_rek >= nominal` tidak relevan
            // (mis. utang pajak pertama: saldo 0, transaksi ini justru yang
            // menambah). Skip cek saldo untuk akun-akun ini.
            //
            // Akun lev1=5 (beban/pendapatan-biaya): debit-natural, tapi
            // akumulasi beban bukan "kas yang tersedia" — validasi sisa kas
            // tidak relevan. Skip cek saldo juga.
            //
            // Akun 1.2.02.* / 1.2.04.* (akumulasi penyusutan): lev1=1 tapi
            // debit-natural-nya "terbalik" — saldo bertambah di sisi kredit,
            // bukan di sisi debit. Cek saldo natural selalu negatif/salah
            // untuk skenario ini (transaksi penyusutan pertama). Skip cek.
            //
            // Akun 1.1.04.* (cadangan kerugian piutang): lev1=1 debit-natural
            // tapi nilainya selalu minus (contra-asset). Kalau plus, justru
            // salah. Skip cek saldo.
            // Akun 1.2.05.01 (Konstruksi Dalam Pengerjaan dan Uang Muka) dan
            // 1.3.01.01 (Aset Lain-lain): dipakai sebagai sumber dana untuk
            // reklasifikasi (uang muka/DP -> beban, pelunasan aset, dll).
            // Saldo kom_saldo akun ini bisa belum teragregasi (stale) sehingga
            // badge saldo tampil 0 walau ledger transaksi sudah punya saldo ->
            // false positive "Nominal transaksi melebihi saldo". Buka blokir
            // cek saldo untuk kedua akun ini.
            var lev1 = sumber_dana.split('.')[0]
            var skipCek = isInventaris
                || (lev1 == '2' || lev1 == '3' || lev1 == '4' || lev1 == '5')
                || sumber_dana.startsWith('1.2.02.')
                || sumber_dana.startsWith('1.2.04.')
                || sumber_dana.startsWith('1.1.04.')
                || sumber_dana === '1.2.05.01'
                || sumber_dana === '1.3.01.01'

            // Nominal minus (koreksi/penyesuaian): ijinkan TANPA cek saldo
            // apapun — nilainya sudah signed dan server-side menerima nilai
            // minus di kolom jumlah.
            var saldo_sen = Math.round(saldo_rek * 100)
            var nominal_sen = Math.round(nominal * 100)

            var saldo_cukup = skipCek
                || (nominal < 0)
                || (nominal >= 0
                    ? (saldo_sen >= nominal_sen)
                    : (saldo_sen <= nominal_sen));

            if (saldo_cukup) {
                var form = $('#FormTransaksi')
                $.ajax({
                    type: 'POST',
                    url: form.attr('action'),
                    data: form.serialize(),
                    success: function(result) {
                        if (result.success) {
                            Swal.fire('Berhasil', result.msg, 'success').then(() => {
                                jenis_transaksi.setChoiceByValue('')

                                $('#notifikasi').html(result.view)
                                var sumber_dana = $('#sumber_dana').val()
                                var tgl_transaksi = $('#tgl_transaksi').val().split('/')

                                setSaldo(sumber_dana, tgl_transaksi)
                            })
                        } else {
                            Swal.fire('Error', result.msg, 'error')
                        }
                    },
                    error: function(result) {
                        const respons = result.responseJSON;

                        Swal.fire('Error', 'Cek kembali input yang anda masukkan', 'error')
                        $.map(respons, function(res, key) {
                            $('#' + key).parent('.input-group.input-group-static').addClass(
                                'is-invalid')
                            $('#msg_' + key).html(res)
                        })
                    }
                })
            } else {
                Swal.fire('Error', 'Nominal transaksi melebihi saldo', 'error')
            }
        })

        $(document).on('change', '#nama_barang', function(e) {
            var value = $(this).val().split('#')

            var id = value[0]
            var unit = parseInt(value[1])
            // NB pada opsi dropdown bisa berupa desimal (mis. 1500.75).
            // parseInt memotongnya; parseFloat + maskMoney membuat penyusutan
            // sisa bulan (round 2 desimal di Inventaris::nilaiBuku) tampil benar.
            var nilai_buku = parseFloat(value[2])

            var harga = nilai_buku / unit

            $('#unit').attr('max', unit)

            $('#unit').val(unit)
            $('#harsat').val(harga)
            $('#_nilai_buku').val(nilai_buku)
            $('#nilai_buku').val(formatter.format(nilai_buku))
            $('#harga_jual').val(formatter.format(nilai_buku))
        })

        $(document).on('change', '#unit', function() {
            var max = parseInt($(this).attr('max'))
            var unit = parseInt($(this).val())

            if (unit > max) {
                $(this).val(max)
                unit = max
            }

            if (unit < 1) {
                $(this).val(max)
                unit = max
            }

            var harga = parseFloat($('#harsat').val())
            var nilai_buku = unit * harga

            $('#_nilai_buku').val(nilai_buku)
            $('#nilai_buku').val(formatter.format(nilai_buku))
            $('#harga_jual').val(formatter.format(nilai_buku))
        })

        $(document).on('change', '#alasan', function() {
            var status = $(this).val()

            var col_harga_jual = false
            if (status == "dijual") {
                var col_harga_jual = true

                $('#col_harga_jual').find('label[for="harga_jual"]').text('Harga Jual')
            }

            if (status == "revaluasi") {
                var col_harga_jual = true

                $('#col_harga_jual').find('label[for="harga_jual"]').text('Harga Revaluasi')
            }

            if (col_harga_jual) {
                $('#col_nilai_buku,#col_unit').attr('class', 'col-sm-4')
                $('#col_harga_jual').show()
                $("#col_harga_jual").focus()
            } else {
                $('#col_nilai_buku,#col_unit').attr('class', 'col-sm-6')
                $('#col_harga_jual').hide()
            }
        })

        $(document).on('click', '#BtndetailTransaksi', function(e) {
            var tahun = $('select#tahun').val()
            var bulan = $('select#bulan').val()
            var hari = $('select#tanggal').val()
            var kode_akun = $('#sumber_dana').val()

            if (kode_akun != '') {
                $.ajax({
                    url: '/transaksi/detail_transaksi',
                    type: 'get',
                    data: {
                        tahun,
                        bulan,
                        hari,
                        kode_akun
                    },
                    success: function(result) {
                        $('#detailTransaksi').modal('show')

                        $('#detailTransaksiLabel').html(result.label)
                        $('#LayoutdetailTransaksi').html(result.view)

                        $('#CetakBuktiTransaksiLabel').html(result.label)
                        $('#LayoutCetakBuktiTransaksi').html(result.cetak)
                    }
                })
            }
        })

        $(document).on('click', '#BtnCetakBuktiTransaksi', function(e) {
            e.preventDefault()

            $('#CetakBuktiTransaksi').modal('toggle')
        })

        $(document).on('click', '.btn-struk', function(e) {
            e.preventDefault()

            var idtp = $(this).attr('data-idtp')
            Swal.fire({
                title: "Cetak Kuitansi Angsuran",
                showDenyButton: true,
                confirmButtonText: "Biasa",
                denyButtonText: "Dot Matrix",
                confirmButtonColor: "#3085d6",
                denyButtonColor: "#3085d6",
            }).then((result) => {
                if (result.isConfirmed) {
                    open_window('/transaksi/angsuran/struk/' + idtp)
                } else if (result.isDenied) {
                    open_window('/transaksi/angsuran/struk_matrix/' + idtp)
                }
            });
        })

        $(document).on('click', '.btn-link', function(e) {
            var action = $(this).attr('data-action')

            open_window(action)
        })

        $(document).on('click', '.btn-reversal', function(e) {
            e.preventDefault()

            var idt = $(this).attr('data-idt')
            $.get('/transaksi/data/' + idt, function(result) {

                $('#rev_idt').val(result.idt)
                $('#rev_idtp').val(result.idtp)
                $('#rev_id_pinj').val(result.id_pinj)
                Swal.fire({
                    title: 'Peringatan',
                    text: 'Setelah menekan tombol Reversal dibawah, maka aplikasi akan membuat transaksi minus (-) senilai Rp. -' +
                        result.jumlah,
                    showCancelButton: true,
                    confirmButtonText: 'Reversal',
                    cancelButtonText: 'Batal',
                    icon: 'warning'
                }).then((result) => {
                    if (result.isConfirmed) {
                        var form = $('#formReversal')
                        $.ajax({
                            type: form.attr('method'),
                            url: form.attr('action'),
                            data: form.serialize(),
                            success: function(result) {
                                if (result.success) {
                                    Swal.fire('Berhasil!', result.msg, 'success')
                                        .then(() => {
                                            childWindow = window.open(
                                                '/simpan_saldo?bulan=' + result
                                                .bulan + '&tahun=' +
                                                result.tahun + '&kode_akun=' +
                                                result.kode_akun, '_blank');
                                            $('#detailTransaksi').modal('hide')
                                        })
                                }
                            }
                        })
                    }
                })
            })
        })

        $(document).on('click', '.btn-delete', function(e) {
            e.preventDefault()

            var idt = $(this).attr('data-idt')
            $.get('/transaksi/data/' + idt, function(result) {

                $('#del_idt').val(result.idt)
                $('#del_idtp').val(result.idtp)
                $('#del_id_pinj').val(result.id_pinj)
                Swal.fire({
                    title: 'Peringatan',
                    text: 'Setelah menekan tombol Hapus Transaksi dibawah, maka transaksi ini akan dihapus dari aplikasi secara permanen.',
                    showCancelButton: true,
                    confirmButtonText: 'Hapus Transaksi',
                    cancelButtonText: 'Batal',
                    icon: 'warning'
                }).then((result) => {
                    if (result.isConfirmed) {
                        var form = $('#formHapus')
                        $.ajax({
                            type: form.attr('method'),
                            url: form.attr('action'),
                            data: form.serialize(),
                            success: function(result) {
                                if (result.success) {
                                    Swal.fire('Berhasil!', result.msg, 'success')
                                        .then(() => {
                                            childWindow = window.open(
                                                '/simpan_saldo?bulan=' + result
                                                .bulan + '&tahun=' +
                                                result.tahun + '&kode_akun=' +
                                                result.kode_akun, '_blank');
                                            $('#detailTransaksi').modal('hide')
                                        })
                                }
                            }
                        })
                    }
                })
            })
        })

        $(document).on('click', '#BtnCetak', function(e) {
            e.preventDefault()

            if ($('#FormCetakDokumenTransaksi').serializeArray().length > 1) {
                $('#FormCetakDokumenTransaksi').submit();
            } else {
                Swal.fire('Error', "Tidak ada transaksi yang dipilih.", 'error')
            }
        })

        function initializeBootstrapTooltip() {
            var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]')),
                tooltipList = tooltipTriggerList.map(function(e) {
                    return new bootstrap.Tooltip(e)
                });
        }

        function setSaldo(sumber_dana, tgl_transaksi) {
            var tahun = tgl_transaksi[2];
            var bulan = tgl_transaksi[1];
            var hari = tgl_transaksi[0];

            $.get('/trasaksi/saldo/' + sumber_dana + '?tahun=' + tahun + '&bulan=' + bulan + '&hari=' + hari,
                function(result) {
                    var parsedSaldo = parseFloat(result.saldo);
                    if (isNaN(parsedSaldo)) {
                        parsedSaldo = 0;
                    }
                    $('#saldo').html(formatter.format(parsedSaldo))
                    $('#saldo_trx').val(parsedSaldo.toFixed(2))
                })
        }
    </script>
@endsection
