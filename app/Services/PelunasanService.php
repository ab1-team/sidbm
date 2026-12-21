<?php

namespace App\Services;

use App\Models\DataPemanfaat;
use App\Models\PinjamanAnggota;
use App\Models\PinjamanKelompok;
use App\Models\RealAngsuran;
use Session;

class PelunasanService
{
    /**
     * Tandai pinjaman LUNAS otomatis saat pembayaran menutup saldo pokok.
     *
     * Sebelumnya pinjaman yang sudah terbayar penuh tetap berstatus A sampai
     * admin menekan tombol Validasi Lunas, sehingga tetap terhitung Aktif.
     */
    public static function tandaiJikaLunas($loanId, $tglLunas = null): bool
    {
        $pinkel = PinjamanKelompok::where('id', $loanId)->first();
        if (! $pinkel || $pinkel->status !== 'A') {
            return false;
        }

        $last = RealAngsuran::where('loan_id', $loanId)
            ->orderBy('tgl_transaksi', 'DESC')
            ->orderBy('id', 'DESC')
            ->first();
        if (! $last) {
            return false;
        }

        if ((float) $last->saldo_pokok > 0) {
            return false;
        }

        $tgl = $tglLunas ?: ($last->tgl_transaksi ?: date('Y-m-d'));
        $lu = date('Y-m-d H:i:s');

        PinjamanKelompok::where('id', $loanId)->update([
            'status' => 'L',
            'tgl_lunas' => $tgl,
            'lu' => $lu,
        ]);

        PinjamanAnggota::where('id_pinkel', $loanId)->where('status', 'A')->update([
            'status' => 'L',
            'tgl_lunas' => $tgl,
            'lu' => $lu,
        ]);

        $lokasi = Session::get('lokasi');
        if ($lokasi) {
            DataPemanfaat::where('id_pinkel', $loanId)
                ->where('lokasi', $lokasi)
                ->where('status', 'A')
                ->update(['status' => 'L', 'lu' => $lu]);
        }

        return true;
    }
}
