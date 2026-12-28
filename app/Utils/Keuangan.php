<?php

namespace App\Utils;

use App\Models\AkunLevel2;
use App\Models\Kecamatan;
use App\Models\PinjamanKelompok;
use App\Models\Rekening;
use App\Models\Saldo;
use App\Models\Transaksi;
use DB;
use Session;

class Keuangan
{
    /** Peta id master sistem_angsuran → masa tunda (grace) dalam bulan. */
    public const SISTEM_GRACE = [11 => 24, 14 => 3, 26 => 6, 15 => 2, 25 => 1, 20 => 12];

    /**
     * Jasa Anuitas (jenis_jasa = 3) hanya boleh untuk sistem angsuran
     * Bulanan (master sistem_angsuran id 1) pada pokok DAN jasa.
     */
    public static function anuitasDiizinkan($sistemPokok, $sistemJasa): bool
    {
        return (string) $sistemPokok === '1' && (string) $sistemJasa === '1';
    }

    /**
     * Interval (kolom `sistem`) + grace dari master sistem_angsuran sebuah
     * pinjaman. Membaca relasi `sis_pokok`/`sis_jasa` bila sudah dimuat, atau
     * query master berdasarkan id. Tanpa DB (test murni) jatuh ke interval 1.
     *
     * @return array{0:int,1:int} [interval, grace]
     */
    public static function intervalPinjaman($pinjaman, string $kolom): array
    {
        $relasi = $kolom === 'sistem_angsuran' ? 'sis_pokok' : 'sis_jasa';
        $id = (int) ($pinjaman->{$kolom} ?? 0);
        $row = null;

        // Eloquent: pakai relasi HANYA bila sudah dimuat (menghindari N+1 di
        // laporan yang memanggil totalJasaPinjaman per baris pinjaman).
        if (is_object($pinjaman) && method_exists($pinjaman, 'relationLoaded')) {
            if ($pinjaman->relationLoaded($relasi)) {
                $row = $pinjaman->{$relasi};
            }
        } elseif (isset($pinjaman->{$relasi})) {
            $row = $pinjaman->{$relasi};
        }

        $interval = 1;
        if ($row && isset($row->sistem)) {
            $interval = max(1, (int) $row->sistem);
        } elseif ($id > 0) {
            $interval = self::sistemInterval($id);
        }

        $grace = self::SISTEM_GRACE[$id] ?? 0;

        return [max(1, $interval), (int) $grace];
    }

    protected static function sistemInterval(int $id): int
    {
        static $cache = [];
        if (array_key_exists($id, $cache)) {
            return $cache[$id];
        }
        $interval = 1;
        try {
            if (function_exists('app') && app()->bound('db')) {
                $row = \App\Models\SistemAngsuran::where('id', $id)->first();
                if ($row) {
                    $interval = max(1, (int) $row->sistem);
                }
            }
        } catch (\Throwable $e) {
            $interval = 1;
        }

        return $cache[$id] = $interval;
    }

    public static function jadwalAnuitas($alokasi, $pros_jasa, int $jangka, $pembulatan = '500', int $interval_pokok = 1, int $interval_jasa = 1, int $grace_pokok = 0): array
    {
        $alokasi = (float) $alokasi;
        $T = max(1, $jangka);
        $Np = max(1, $interval_pokok);
        $Nj = max(1, $interval_jasa);
        $grace = max(0, min($grace_pokok, $T));

        // i = (pros_jasa/100) / jangka ; pros_jasa legacy = total sepanjang tenor
        $i = ((float) $pros_jasa / 100) / $T;

        // Titik pembayaran pokok: akhir tiap periode interval. Bila tenor tidak
        // habis dibagi interval, sisa pokok dilunasi di bulan terakhir.
        $events = [];
        for ($m = $grace + $Np; $m <= $T; $m += $Np) {
            $events[] = $m;
        }
        if ($events === [] || end($events) < $T) {
            $events[] = $T;
        }
        $n = count($events);

        // Anuitas dihitung per PERIODE POKOK (suku periodik r = i * interval),
        // bukan per bulan lalu dikelompokkan. Bunga tetap diakrualkan tiap
        // bulan dari saldo pokok berjalan — saldo baru turun saat cicilan
        // pokok benar-benar dibayar (bulan kelipatan interval).
        $r = $i * $Np;
        $pmt = $r > 0 ? ($alokasi * $r) / (1 - (1 + $r) ** (-$n)) : $alokasi / $n;
        $angsuran = (float) self::pembulatan($pmt, (string) $pembulatan);

        $eventMap = array_flip($events);
        $last = end($events);
        $pokok = array_fill(1, $T, 0.0);
        $jasaBulan = [];
        $saldo = $alokasi;
        $accJasa = 0.0;

        for ($k = 1; $k <= $T; $k++) {
            $jasaBulan[$k] = (float) self::pembulatan($saldo * $i, (string) $pembulatan);
            $accJasa += $jasaBulan[$k];

            if (isset($eventMap[$k])) {
                if ($k === $last) {
                    // Amortisasi penutup: seluruh sisa supaya Σ pokok tepat.
                    $pokok[$k] = round($saldo, 2);
                } else {
                    $pokok[$k] = round($angsuran - $accJasa, 2);
                    if ($pokok[$k] > $saldo) {
                        $pokok[$k] = round($saldo, 2);
                    }
                    if ($pokok[$k] < 0) {
                        $pokok[$k] = 0.0;
                    }
                }
                $saldo = round($saldo - $pokok[$k], 2);
                if ($saldo < 0.5) {
                    $saldo = 0.0;
                }
                $accJasa = 0.0;
            }
        }

        // Jasa dibayar mengikuti interval jasa (mis. jasa 12-bulanan): nilai
        // bulanan dijumlahkan ke bulan kelipatan interval.
        if ($Nj > 1) {
            $jasa = [];
            $acc = 0.0;
            for ($k = 1; $k <= $T; $k++) {
                $acc += $jasaBulan[$k];
                if ($k % $Nj === 0 || $k === $T) {
                    $jasa[$k] = $acc;
                    $acc = 0.0;
                } else {
                    $jasa[$k] = 0.0;
                }
            }
        } else {
            $jasa = $jasaBulan;
        }

        return [
            'pokok' => $pokok,
            'jasa' => $jasa,
            'angsuran' => $angsuran,
            'total_jasa' => (float) array_sum($jasa),
        ];
    }

    /**
     * Gabungkan jadwal bulanan (mis. anuitas) ke titik pembayaran sesuai
     * interval POKOK dan JASA secara terpisah.
     *
     * Contoh loan 1364: sistem_angsuran = 8 (pokok 8-bulanan) dan sa_jasa = 1
     * (jasa bulanan) → pokok dijumlahkan dan dibayar di bulan ke-8, sedangkan
     * jasa tetap muncul tiap bulan.
     *
     * Bulan tanpa pembayaran bernilai 0. Tenor yang tidak habis dibagi
     * interval diselesaikan pada bulan terakhir.
     *
     * @param  array{pokok: array<int,float|int>, jasa: array<int,float|int>, angsuran?: float|int}  $jadwal
     * @return array{pokok: array<int,float|int>, jasa: array<int,float|int>, angsuran: float|int, total_jasa: float}
     */
    public static function gabungInterval(array $jadwal, int $interval_pokok, int $interval_jasa, int $jangka): array
    {
        $interval_pokok = max(1, $interval_pokok);
        $interval_jasa = max(1, $interval_jasa);
        $jangka = max(1, $jangka);

        $pokok = [];
        $jasa = [];
        $akum_p = 0;
        $akum_j = 0;

        for ($i = 1; $i <= $jangka; $i++) {
            $akum_p += $jadwal['pokok'][$i] ?? 0;
            $akum_j += $jadwal['jasa'][$i] ?? 0;

            if ($i % $interval_pokok === 0) {
                $pokok[$i] = $akum_p;
                $akum_p = 0;
            } else {
                $pokok[$i] = 0;
            }

            if ($i % $interval_jasa === 0) {
                $jasa[$i] = $akum_j;
                $akum_j = 0;
            } else {
                $jasa[$i] = 0;
            }
        }

        // Tenor tidak habis dibagi interval: sisa dibayar di bulan terakhir.
        if ($akum_p != 0) {
            $pokok[$jangka] = ($pokok[$jangka] ?? 0) + $akum_p;
        }
        if ($akum_j != 0) {
            $jasa[$jangka] = ($jasa[$jangka] ?? 0) + $akum_j;
        }

        return [
            'pokok' => $pokok,
            'jasa' => $jasa,
            'angsuran' => $jadwal['angsuran'] ?? 0,
            'total_jasa' => (float) array_sum($jasa),
        ];
    }

    /**
     * Total jasa pinjaman sesuai metode (jenis_jasa). Untuk anuitas/efektif
     * total jasa TIDAK sama dengan pros_jasa% x alokasi — nilainya harus
     * diambil dari Σ jasa jadwal, karena bunga menurun dari saldo pokok.
     *
     * Dipakai oleh penyimpanan saldo jasa (real_angsuran), laporan, dan
     * dokumen agar angka konsisten dengan jadwal yang benar-benar ditagih.
     *
     * @param  object  $pinkel  butuh: alokasi/proposal/verifikasi, pros_jasa, jangka, jenis_jasa, status
     */
    public static function totalJasaPinjaman($pinkel, $pembulatan = '500'): float
    {
        $alokasi = self::alokasiPinjaman($pinkel);
        $jenis = (string) ($pinkel->jenis_jasa ?? '1');

        if ($jenis === '3') {
            [$interval_p, $grace_p] = self::intervalPinjaman($pinkel, 'sistem_angsuran');
            [$interval_j] = self::intervalPinjaman($pinkel, 'sa_jasa');

            $jadwal = self::jadwalAnuitas(
                $alokasi,
                $pinkel->pros_jasa ?? 0,
                (int) ($pinkel->jangka ?? 0),
                $pembulatan,
                $interval_p,
                $interval_j,
                $grace_p
            );

            return (float) $jadwal['total_jasa'];
        }

        return (float) ($alokasi * ((float) ($pinkel->pros_jasa ?? 0) / 100));
    }

    /**
     * Alokasi pinjaman sesuai status (paritas GenerateService::getAlokasi).
     */
    public static function alokasiPinjaman($pinjaman): float
    {
        if (($pinjaman->status ?? null) === 'P') {
            return (float) ($pinjaman->proposal ?? 0);
        }
        if (($pinjaman->status ?? null) === 'V') {
            return (float) ($pinjaman->verifikasi ?? 0);
        }

        return (float) ($pinjaman->alokasi ?? 0);
    }

    /**
     * Nilai pembulatan yang mengikat SATU pinjaman.
     *
     * Kolom `pembulatan` di tabel pinjaman (format legacy: '500' | '+1000' |
     * '-500') dipakai bila terisi. Bila NULL/kosong, mewarisi
     * kecamatan.pembulatan seperti perilaku lama — sehingga seluruh pinjaman
     * existing tetap identik sampai ada override per pinjaman.
     *
     * @param  object  $pinjaman  butuh properti `pembulatan`
     * @param  object|null  $kec  opsional, menghindari query ulang
     */
    public static function pembulatanPinjaman($pinjaman, $kec = null)
    {
        $nilai = $pinjaman->pembulatan ?? null;
        if ($nilai !== null && $nilai !== '') {
            return (string) $nilai;
        }

        if (! $kec) {
            $kec = Kecamatan::where('id', Session::get('lokasi'))->first();
        }

        return (string) ($kec->pembulatan ?? '500');
    }

    /**
     * Nilai override pembulatan yang EKSPLISIT di pinjaman, atau null.
     *
     * Beda dengan pembulatanPinjaman(): helper ini TIDAK jatuh ke kecamatan.
     * Dipakai jalur yang memanggil bulatkan() legacy — rumusnya beda dengan
     * pembulatan(), jadi bila pinjaman tak punya override harus tetap memanggil
     * bulatkan() tanpa argumen agar perilaku lama identik.
     */
    public static function pembulatanEksplisit($pinjaman)
    {
        $nilai = $pinjaman->pembulatan ?? null;

        return ($nilai === null || $nilai === '') ? null : (string) $nilai;
    }

    /**
     * Normalisasi nilai pembulatan hasil form ke format kolom.
     *
     * - nilai bertanda `+1000`/`-500` dipakai apa adanya;
     * - angka polos digabung dengan sistem ('+' ke atas, '-' ke bawah);
     * - kosong → NULL (warisan kecamatan).
     *
     * Hanya menangani pembulatan. Aturan angsuran khusus lokasi tidak
     * lewat kolom ini — lihat config/angsuran_khusus.php.
     */
    public static function normalisasiPembulatan($nilai, $sistem = null)
    {
        $nilai = trim((string) $nilai);
        if ($nilai === '') {
            return null;
        }
        if ($nilai[0] === '+' || $nilai[0] === '-') {
            return $nilai;
        }

        return ((string) $sistem).$nilai;
    }

    /**
     * Profil angsuran KHUSUS untuk lokasi/kecamatan tempat pinjaman ini
     * berada (NULL = tidak ada aturan khusus).
     *
     * Sumber kebenaran: config/angsuran_khusus.php — bukan kolom
     * `pembulatan` (itu khusus pembulatan per pinjaman: 500/+/-/NULL).
     * Menambah perlakuan khusus lokasi lain = tambah entri config,
     * tanpa mengubah logika dan tanpa hardcode di kode perhitungan.
     *
     * Lokasi diambil dari $pinjaman->lokasi bila ada, otherwise Session
     * 'lokasi', otherwise field relasi kecamatan.
     *
     * Mengembalikan profil config (rasio atau eksak) yang cocok, atau null.
     */
    public static function profilAngsuranRasio($pinjaman, $jangkaPinjaman = null, $alokasi = null)
    {
        // Lokasi: preferensi dari pinjaman, lalu relasi kecamatan.
        // Session hanya dibaca bila container Laravel & session terikat
        // (test unit murni PHPUnit tidak punya keduanya → aman return null).
        $lokasi = $pinjaman->lokasi ?? null;
        if ($lokasi === null && isset($pinjaman->kec)) {
            $lokasi = $pinjaman->kec->id ?? null;
        }
        $hasApp = function_exists('app') && \Illuminate\Container\Container::getInstance();
        if ($lokasi === null && $hasApp && app()->bound('session')) {
            $lokasi = \Illuminate\Support\Facades\Session::get('lokasi');
        }
        if ($lokasi === null) {
            return null;
        }

        if (! $hasApp || ! app()->bound('config')) {
            return null;
        }

        $alokasi = $alokasi ?? ($pinjaman->alokasi ?? null);

        // Profil rasio dan eksak adalah dua entri config terpisah untuk
        // lokasi yang sama. Yang cocok dengan tenor (dan batas alokasi)
        // yang dipakai; selebihnya jatuh ke perhitungan normal.
        foreach (['angsuran_khusus.profil_rasio', 'angsuran_khusus.angsuran_eksak'] as $sumber) {
            $profil = config("{$sumber}.{$lokasi}");
            if (! is_array($profil)) {
                continue;
            }
            if (! self::jangkaProfilSesuai($profil, $jangkaPinjaman)
                || ! self::alokasiProfilSesuai($profil, $alokasi)) {
                continue;
            }

            return $profil;
        }

        return null;
    }

    /** Profil hanya berlaku pada tenor yang ditentukan di config. */
    private static function jangkaProfilSesuai($profil, $jangkaPinjaman)
    {
        if (! isset($profil['jangka']) || $jangkaPinjaman === null) {
            return true;
        }

        return (int) $profil['jangka'] === (int) $jangkaPinjaman;
    }

    /** Batas bawah alokasi untuk profil eksak; pinjaman kecil tetap normal. */
    private static function alokasiProfilSesuai($profil, $alokasi)
    {
        if (! isset($profil['alokasi_min']) || $alokasi === null || $alokasi === '') {
            return true;
        }

        return (float) $alokasi > (float) $profil['alokasi_min'];
    }

    /**
     * Jadwal angsuran profil rasio tetap (format `r<pokok>-<jasa>`).
     *
     * Pokok rutin = alokasi * pokok_per_juta / 1.000.000; jasa bulan sama,
     * sehingga nominal mengikuti kelipatan alokasi. Angsuran terakhir pokok =
     * sisa sehingga Σ pokok == alokasi persis.
     *
     * Profil `tanpa_pembulatan` memakai pokok = alokasi / jangka dan
     * jasa = alokasi * pros_jasa / 100 / jangka, dibulatkan ke rupiah
     * bulat dengan round() — tanpa memanggil pembulatan().
     */
    public static function jadwalProfilRasio($alokasi, $jangka, $profil)
    {
        if ($jangka < 1) {
            return null;
        }

        if (! empty($profil['tanpa_pembulatan'])) {
            $pokok_rutin = round($alokasi / $jangka, 0);
            $jasa_rutin = round($alokasi * (float) ($profil['pros_jasa'] ?? 0) / 100 / $jangka, 0);
        } else {
            $pokok_rutin = round(($alokasi / 1000000) * $profil['pokok_per_juta'], 0);
            $jasa_rutin = round(($alokasi / 1000000) * $profil['jasa_per_juta'], 0);
        }

        $rencana = ['pokok' => [], 'jasa' => []];
        for ($j = 1; $j <= $jangka; $j++) {
            $pokok = ($j === $jangka)
                ? max(0, $alokasi - ($pokok_rutin * ($jangka - 1)))
                : $pokok_rutin;
            $rencana['pokok'][$j] = $pokok;
            $rencana['jasa'][$j] = $jasa_rutin;
        }

        return $rencana;
    }

    public static function bulatkan($angka, $pembulatanOverride = null)
    {
        $angka = round($angka);

        // Override per pinjaman memakai satu rumus dengan pembulatan() supaya
        // tanda '+' (ke atas) / '-' (ke bawah) berlaku identik di semua jalur.
        // Tanpa override, pertahankan perilaku legacy apa adanya.
        if ($pembulatanOverride !== null && $pembulatanOverride !== '') {
            return self::pembulatan($angka, (string) $pembulatanOverride);
        }

        $kec = Kecamatan::where('id', Session::get('lokasi'))->first();
        $pembulatan = number_format($kec->pembulatan, 0, '', '');
        $ratusan = substr($angka, -3);
        $nilai_tengah = $pembulatan / 2;

        if ($ratusan < $nilai_tengah) {
            $akhir = $angka - $ratusan;
        } else {
            $akhir = $angka + ($pembulatan - $ratusan);
        }

        return $akhir;
    }

    public static function pembulatan($angka, $pembulatan = null, $dump = false)
    {
        $angka = round($angka);

        if ($pembulatan == null) {
            $kec = Kecamatan::where('id', Session::get('lokasi'))->first();
            $pembulatan = (string) $kec->pembulatan;
        }

        $sistem = 'auto';
        if (self::startWith($pembulatan, '+')) {
            $sistem = 'keatas';
            $pembulatan = intval($pembulatan);
        }

        if (self::startWith($pembulatan, '-')) {
            $sistem = 'kebawah';
            $pembulatan = intval($pembulatan * -1);
        }

        $ratusan = substr($angka, -strlen($pembulatan / 2));
        $nilai_tengah = $pembulatan / 2;

        $akhir = $angka;
        if ($ratusan > 0) {
            if ($sistem == 'keatas') {
                $akhir = $angka + ($pembulatan - $ratusan);
            }

            if ($sistem == 'kebawah') {
                $akhir = $angka - $ratusan;
            }

            if ($sistem == 'auto') {
                if ($ratusan <= $nilai_tengah) {
                    $akhir = $angka - $ratusan;
                } else {
                    $akhir = $angka + ($pembulatan - $ratusan);
                }
            }
        }

        return $akhir;
    }

    public static function startWith($string, $startString)
    {
        $string = (string) $string;
        $len = strlen($startString);

        return substr($string, 0, $len) === $startString;
    }

    public function penyebut($nilai)
    {
        $nilai = abs($nilai);
        $huruf = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
        $temp = '';
        if ($nilai < 12) {
            $temp = ' '.$huruf[$nilai];
        } elseif ($nilai < 20) {
            $temp = $this->penyebut($nilai - 10).' belas';
        } elseif ($nilai < 100) {
            $temp = $this->penyebut($nilai / 10).' puluh'.$this->penyebut($nilai % 10);
        } elseif ($nilai < 200) {
            $temp = ' seratus'.$this->penyebut($nilai - 100);
        } elseif ($nilai < 1000) {
            $temp = $this->penyebut($nilai / 100).' ratus'.$this->penyebut($nilai % 100);
        } elseif ($nilai < 2000) {
            $temp = ' seribu'.$this->penyebut($nilai - 1000);
        } elseif ($nilai < 1000000) {
            $temp = $this->penyebut($nilai / 1000).' ribu'.$this->penyebut($nilai % 1000);
        } elseif ($nilai < 1000000000) {
            $temp = $this->penyebut($nilai / 1000000).' juta'.$this->penyebut($nilai % 1000000);
        } elseif ($nilai < 1000000000000) {
            $temp = $this->penyebut($nilai / 1000000000).' milyar'.$this->penyebut(fmod($nilai, 1000000000));
        } elseif ($nilai < 1000000000000000) {
            $temp = $this->penyebut($nilai / 1000000000000).' trilyun'.$this->penyebut(fmod($nilai, 1000000000000));
        }

        return $temp;
    }

    public function terbilang($nilai)
    {
        if ($nilai < 0) {
            $hasil = 'minus '.trim($this->penyebut($nilai));
        } else {
            $hasil = trim($this->penyebut($nilai));
        }

        return ucwords($hasil);
    }

    public function Saldo($tgl_kondisi, $kode_akun)
    {
        $thn_kondisi = explode('-', $tgl_kondisi)[0];
        $awal_tahun = $thn_kondisi.'-01-01';
        $thn_lalu = $thn_kondisi - 1;

        $rekening = Rekening::select(
            DB::raw("SUM(tb$thn_lalu) as debit"),
            DB::raw("SUM(tbk$thn_lalu) as kredit"),
            DB::raw('(SELECT sum(jumlah) as dbt FROM 
            transaksi_'.Session::get('lokasi').' as td WHERE 
            td.rekening_debit=rekening_'.Session::get('lokasi').'.kode_akun AND 
            td.tgl_transaksi BETWEEN "'.$awal_tahun.'" AND "'.$tgl_kondisi.'"
            ) as saldo_debit'),
            DB::raw('(SELECT sum(jumlah) as dbt FROM 
            transaksi_'.Session::get('lokasi').' as td WHERE 
            td.rekening_kredit=rekening_'.Session::get('lokasi').'.kode_akun AND 
            td.tgl_transaksi BETWEEN "'.$awal_tahun.'" AND "'.$tgl_kondisi.'"
            ) as saldo_kredit'),
            'kode_akun'
        )
            ->groupBy(DB::raw('kode_akun', 'jenis_mutasi'))->where('kode_akun', $kode_akun)->first();

        $lev1 = explode('.', $kode_akun)[0];
        $jenis_mutasi = 'kredit';
        if ($lev1 == '1' || $lev1 == '5') {
            $jenis_mutasi = 'debet';
        }

        if (strtolower($jenis_mutasi) == 'debet') {
            $saldo = ($rekening->debit - $rekening->kredit) + $rekening->saldo_debit - $rekening->saldo_kredit;
        } elseif (strtolower($jenis_mutasi) == 'kredit') {
            $saldo = ($rekening->kredit - $rekening->debit) + $rekening->saldo_kredit - $rekening->saldo_debit;
        }

        return $saldo;
    }

    // Sum Saldo Debit
    public function saldoD($tgl_kondisi, $kode_akun)
    {
        $thn_kondisi = explode('-', $tgl_kondisi)[0];
        $awal_tahun = $thn_kondisi.'-01-01';

        $trx = Transaksi::where('rekening_debit', $kode_akun)->whereBetween('tgl_transaksi', [$awal_tahun, $tgl_kondisi])->sum('jumlah');

        return $trx;
    }

    // Sum Saldo Kredit
    public function saldoK($tgl_kondisi, $kode_akun)
    {
        $thn_kondisi = explode('-', $tgl_kondisi)[0];
        $awal_tahun = $thn_kondisi.'-01-01';

        $trx = Transaksi::where('rekening_kredit', $kode_akun)->whereBetween('tgl_transaksi', [$awal_tahun, $tgl_kondisi])->sum('jumlah');

        return $trx;
    }

    public function komSaldo($rek)
    {
        $awal_debit = 0;
        $saldo_debit = 0;
        $awal_kredit = 0;
        $saldo_kredit = 0;

        $nomor = 0;
        foreach ($rek->kom_saldo as $kom_saldo) {
            if ($nomor > 2) {
                continue;
            }

            if ($kom_saldo->bulan == 0) {
                $awal_debit += floatval($kom_saldo->debit);
                $awal_kredit += floatval($kom_saldo->kredit);
            } else {
                $saldo_debit += floatval($kom_saldo->debit);
                $saldo_kredit += floatval($kom_saldo->kredit);
            }

            $nomor++;
        }

        if ($rek->lev1 == 1 || $rek->lev1 == '5') {
            $saldo_awal = $awal_debit - $awal_kredit;
            $saldo = $saldo_awal + ($saldo_debit - $saldo_kredit);
        } else {
            $saldo_awal = $awal_kredit - $awal_debit;
            $saldo = $saldo_awal + ($saldo_kredit - $saldo_debit);
        }

        return $saldo;
    }

    public function komSaldoAwal($rek)
    {
        $awal_debit = 0;
        $awal_kredit = 0;

        $nomor = 0;
        foreach ($rek->kom_saldo as $kom_saldo) {
            if ($nomor > 2) {
                continue;
            }

            if ($kom_saldo->bulan == 0) {
                $awal_debit += floatval($kom_saldo->debit);
                $awal_kredit += floatval($kom_saldo->kredit);
            }

            $nomor++;
        }

        if ($rek->lev1 == 1 || $rek->lev1 == '5') {
            $saldo_awal = $awal_debit - $awal_kredit;
        } else {
            $saldo_awal = $awal_kredit - $awal_debit;
        }

        return $saldo_awal;
    }

    public function saldoBulanIni($rek)
    {
        $awal_debit = 0;
        $saldo_debit = 0;
        $awal_kredit = 0;
        $saldo_kredit = 0;

        $nomor = 0;

        $bulan_terbesar = 0;
        foreach ($rek->kom_saldo as $kom_saldo) {
            if ($nomor > 2) {
                continue;
            }

            if ($bulan_terbesar == 0) {
                if ($kom_saldo->bulan - 1 >= 0) {
                    $bulan_terbesar = $kom_saldo->bulan;
                    $saldo_debit -= floatval($kom_saldo->debit);
                    $saldo_kredit -= floatval($kom_saldo->kredit);
                } else {
                    $bulan_terbesar += 1;
                }

                continue;
            }

            if ($bulan_terbesar != 0) {
                $saldo_debit += floatval($kom_saldo->debit);
                $saldo_kredit += floatval($kom_saldo->kredit);

                $bulan_terbesar = $kom_saldo->bulan;
            }

            $nomor++;
        }

        if ($rek->lev1 == 1 || $rek->lev1 == '5') {
            $saldo_awal = $awal_debit - $awal_kredit;
            $saldo = $saldo_awal + ($saldo_debit - $saldo_kredit);
        } else {
            $saldo_awal = $awal_kredit - $awal_debit;
            $saldo = $saldo_awal + ($saldo_kredit - $saldo_debit);
        }

        return $saldo;
    }

    public function saldoKas($tgl_kondisi)
    {
        $tanggal = explode('-', $tgl_kondisi);
        $thn = $tanggal[0];
        $bln = $tanggal[1];
        $tgl = $tanggal[2];

        $saldo = 0;
        if ($bln == 12) {
            $rekening = Rekening::where('kode_akun', 'like', '1.1.01%')->where(function ($query) use ($tgl_kondisi) {
                $query->whereNull('tgl_nonaktif')->orwhere('tgl_nonaktif', '>', $tgl_kondisi);
            })->orwhere('kode_akun', 'like', '1.1.02%')->with([
                'kom_saldo' => function ($query) use ($thn) {
                    $query->where([
                        ['tahun', $thn + 1],
                        ['bulan', '0'],
                    ]);
                },
            ])->get();
        } else {
            $rekening = Rekening::where(function ($query) use ($tgl_kondisi) {
                $query->whereNull('tgl_nonaktif')->orwhere('tgl_nonaktif', '>', $tgl_kondisi);
            })->where(function ($query) {
                $query->where('kode_akun', 'like', '1.1.01%')->orwhere('kode_akun', 'like', '1.1.02%');
            })->with([
                'kom_saldo' => function ($query) use ($thn, $bln) {
                    $query->where('tahun', $thn)->where(function ($query) use ($bln) {
                        $query->where('bulan', '0')->orwhere('bulan', $bln);
                    });
                },
            ])->get();
        }
        foreach ($rekening as $rek) {
            $awal_debit = 0;
            $saldo_debit = 0;
            $awal_kredit = 0;
            $saldo_kredit = 0;

            $nomor = 0;
            foreach ($rek->kom_saldo as $kom_saldo) {
                if ($nomor > 2) {
                    continue;
                }

                if ($kom_saldo->bulan == 0) {
                    $awal_debit += floatval($kom_saldo->debit);
                    $awal_kredit += floatval($kom_saldo->kredit);
                } else {
                    $saldo_debit += floatval($kom_saldo->debit);
                    $saldo_kredit += floatval($kom_saldo->kredit);
                }

                $nomor++;
            }

            if ($rek->lev1 < 2) {
                $saldo_awal = $awal_debit - $awal_kredit;
                $saldo += $saldo_awal + ($saldo_debit - $saldo_kredit);
            } else {
                $saldo_awal = $awal_kredit - $awal_debit;
                $saldo += $saldo_awal + ($saldo_kredit - $saldo_debit);
            }
        }

        return $saldo;
    }

    public function saldoAwal($tgl_kondisi, $kode_akun)
    {
        $thn_kondisi = explode('-', $tgl_kondisi)[0];
        $saldo = Saldo::where([
            ['tahun', $thn_kondisi],
            ['bulan', '0'],
            ['kode_akun', $kode_akun],
        ])->first();

        return [
            'debit' => floatval($saldo->debit ?? 0),
            'kredit' => floatval($saldo->kredit ?? 0),
        ];
    }

    public function saldoPerBulan($tgl_kondisi, $kode_akun)
    {
        $thn = explode('-', $tgl_kondisi)[0];
        $bln = explode('-', $tgl_kondisi)[1];

        if ($bln < '1') {
            return [
                'debit' => '0',
                'kredit' => '0',
            ];
        }

        $saldo = Saldo::where([
            ['tahun', $thn],
            ['bulan', $bln],
            ['kode_akun', $kode_akun],
        ])->first();

        return [
            'debit' => floatval($saldo->debit),
            'kredit' => floatval($saldo->kredit),
        ];
    }

    public function pendapatan($tgl_kondisi)
    {
        $data = [
            'tahun' => explode('-', $tgl_kondisi)[0],
            'bulan' => explode('-', $tgl_kondisi)[1],
        ];

        $saldo = 0;
        $rekening = Rekening::where('lev1', '4')->where(function ($query) use ($tgl_kondisi) {
            $query->whereNull('tgl_nonaktif')->orwhere('tgl_nonaktif', '>', $tgl_kondisi);
        })->with([
            'kom_saldo' => function ($query) use ($data) {
                $query->where('tahun', $data['tahun'])->where(function ($query) use ($data) {
                    $query->where('bulan', '0')->orwhere('bulan', $data['bulan']);
                });
            },
        ])->get();
        foreach ($rekening as $rek) {
            $saldo += $this->komSaldo($rek);
        }

        return $saldo;
    }

    public function biaya($tgl_kondisi)
    {
        $data = [
            'tahun' => explode('-', $tgl_kondisi)[0],
            'bulan' => explode('-', $tgl_kondisi)[1],
        ];

        $saldo = 0;
        $rekening = Rekening::where('lev1', '5')->where(function ($query) use ($tgl_kondisi) {
            $query->whereNull('tgl_nonaktif')->orwhere('tgl_nonaktif', '>', $tgl_kondisi);
        })->with([
            'kom_saldo' => function ($query) use ($data) {
                $query->where('tahun', $data['tahun'])->where(function ($query) use ($data) {
                    $query->where('bulan', '0')->orwhere('bulan', $data['bulan']);
                });
            },
        ])->get();
        foreach ($rekening as $rek) {
            $saldo += $this->komSaldo($rek);
        }

        return $saldo;
    }

    public function surplus($tgl_kondisi)
    {
        $pendapatan = $this->pendapatan($tgl_kondisi);
        $biaya = $this->biaya($tgl_kondisi);

        return $pendapatan - $biaya;
    }

    public function laba_rugi($tgl_kondisi)
    {
        $array_tgl = explode('-', $tgl_kondisi);
        $tahun = $array_tgl[0];
        $bulan = $array_tgl[1];
        $hari = $array_tgl[2];
        $surplus = Rekening::where([
            ['lev1', '>=', '4'],
        ])->where(function ($query) use ($tgl_kondisi) {
            $query->whereNull('tgl_nonaktif')->orwhere('tgl_nonaktif', '>', $tgl_kondisi);
        })->with([
            'kom_saldo' => function ($query) use ($tahun, $bulan) {
                $query->where('tahun', $tahun)->where(function ($query) use ($bulan) {
                    $query->where('bulan', '0')->orwhere('bulan', $bulan);
                });
            },
        ])->orderBy('kode_akun', 'ASC')->get();

        $pendapatan = 0;
        $biaya = 0;
        foreach ($surplus as $sp) {
            $awal_debit = 0;
            $saldo_debit = 0;
            $awal_kredit = 0;
            $saldo_kredit = 0;

            $nomor = 0;
            foreach ($sp->kom_saldo as $kom_saldo) {
                if ($nomor > 2) {
                    continue;
                }

                if ($kom_saldo->bulan == 0) {
                    $awal_debit += floatval($kom_saldo->debit);
                    $awal_kredit += floatval($kom_saldo->kredit);
                } else {
                    $saldo_debit += floatval($kom_saldo->debit);
                    $saldo_kredit += floatval($kom_saldo->kredit);
                }

                $nomor++;
            }

            if ($sp->lev1 == 5) {
                $saldo_awal = $awal_debit - $awal_kredit;
                $biaya += $saldo_awal + ($saldo_debit - $saldo_kredit);
            } else {
                $saldo_awal = $awal_kredit - $awal_debit;
                $pendapatan += $saldo_awal + ($saldo_kredit - $saldo_debit);
            }
        }

        return $pendapatan - $biaya;
    }

    public function tingkat_kesehatan($tgl_kondisi, $data = [])
    {
        $tgl = explode('-', $tgl_kondisi);
        $data['tahun'] = $tgl[0];
        $data['bulan'] = $tgl[1];
        $data['tanggal'] = $tgl[2];
        $data['lokasi'] = Session::get('lokasi');
        $data['tgl_kondisi'] = $tgl_kondisi;

        $sum_nunggak_pokok = 0;
        $sum_nunggak_jasa = 0;
        $sum_saldo_pokok = 0;
        $sum_saldo_jasa = 0;
        $sum_kolek1 = 0;
        $sum_kolek2 = 0;
        $sum_kolek3 = 0;

        $pinjaman_kelompok = PinjamanKelompok::where('sistem_angsuran', '!=', '12')
            ->where(function ($query) use ($data) {
                $query->where([
                    ['status', 'A'],
                    ['tgl_cair', '<=', $data['tgl_kondisi']],
                ])->orwhere([
                    ['status', 'L'],
                    ['tgl_cair', '<=', $data['tgl_kondisi']],
                    ['tgl_lunas', '>=', "$data[tahun]-01-01"],
                ])->orwhere([
                    ['status', 'L'],
                    ['tgl_lunas', '<=', $data['tgl_kondisi']],
                    ['tgl_lunas', '>=', "$data[tahun]-01-01"],
                ])->orwhere([
                    ['status', 'R'],
                    ['tgl_cair', '<=', $data['tgl_kondisi']],
                    ['tgl_lunas', '>=', "$data[tahun]-01-01"],
                ])->orwhere([
                    ['status', 'R'],
                    ['tgl_lunas', '<=', $data['tgl_kondisi']],
                    ['tgl_lunas', '>=', "$data[tahun]-01-01"],
                ])->orwhere([
                    ['status', 'H'],
                    ['tgl_cair', '<=', $data['tgl_kondisi']],
                    ['tgl_lunas', '>=', "$data[tahun]-01-01"],
                ])->orwhere([
                    ['status', 'H'],
                    ['tgl_lunas', '<=', $data['tgl_kondisi']],
                    ['tgl_lunas', '>=', "$data[tahun]-01-01"],
                ]);
            })->with([
                'saldo' => function ($query) use ($data) {
                    $query->where('tgl_transaksi', '<=', $data['tgl_kondisi']);
                },
                'target' => function ($query) use ($data) {
                    $query->where('jatuh_tempo', '<=', $data['tgl_kondisi']);
                },
            ])->get();

        foreach ($pinjaman_kelompok as $pinkel) {
            $real_pokok = 0;
            $real_jasa = 0;
            $sum_pokok = 0;
            $sum_jasa = 0;
            $saldo_pokok = $pinkel->alokasi;
            $saldo_jasa = 0;
            if ($pinkel->pros_jasa > 0) {
                $saldo_jasa = $pinkel->pros_jasa == 0 ? 0 : $pinkel->alokasi * ($pinkel->pros_jasa / 100);
            }
            if ($pinkel->saldo) {
                $real_pokok = $pinkel->saldo->realisasi_pokok;
                $real_jasa = $pinkel->saldo->realisasi_jasa;
                $sum_pokok = $pinkel->saldo->sum_pokok;
                $sum_jasa = $pinkel->saldo->sum_jasa;
                $saldo_pokok = $pinkel->saldo->saldo_pokok;
                $saldo_jasa = $pinkel->saldo->saldo_jasa;
            }

            $target_pokok = 0;
            $target_jasa = 0;
            $wajib_pokok = 0;
            $wajib_jasa = 0;
            $angsuran_ke = 0;
            if ($pinkel->target) {
                $target_pokok = $pinkel->target->target_pokok;
                $target_jasa = $pinkel->target->target_jasa;
                $wajib_pokok = $pinkel->target->wajib_pokok;
                $wajib_jasa = $pinkel->target->wajib_jasa;
                $angsuran_ke = $pinkel->target->angsuran_ke;
            }

            $tunggakan_pokok = $target_pokok - $sum_pokok;
            if ($tunggakan_pokok < 0) {
                $tunggakan_pokok = 0;
            }
            $tunggakan_jasa = $target_jasa - $sum_jasa;
            if ($tunggakan_jasa < 0) {
                $tunggakan_jasa = 0;
            }

            if ($pinkel->tgl_lunas <= $data['tgl_kondisi'] && $pinkel->status == 'L') {
                $tunggakan_pokok = 0;
                $tunggakan_jasa = 0;
                $saldo_pokok = 0;
                $saldo_jasa = 0;
            } elseif ($pinkel->tgl_lunas <= $data['tgl_kondisi'] && $pinkel->status == 'R') {
                $tunggakan_pokok = 0;
                $tunggakan_jasa = 0;
                $saldo_pokok = 0;
                $saldo_jasa = 0;
            } elseif ($pinkel->tgl_lunas <= $data['tgl_kondisi'] && $pinkel->status == 'H') {
                $tunggakan_pokok = 0;
                $tunggakan_jasa = 0;
                $saldo_pokok = 0;
                $saldo_jasa = 0;
            }

            $tgl_cair = explode('-', $pinkel->tgl_cair);
            $th_cair = $tgl_cair[0];
            $bl_cair = $tgl_cair[1];
            $tg_cair = $tgl_cair[2];

            $selisih_tahun = ($data['tahun'] - $th_cair) * 12;
            $selisih_bulan = $data['bulan'] - $bl_cair;

            $selisih = $selisih_bulan + $selisih_tahun;

            $_kolek = 0;
            if ($wajib_pokok != '0') {
                $_kolek = ($tunggakan_pokok / $wajib_pokok);
            }
            $kolek = round($_kolek + ($selisih - $angsuran_ke));
            if ($kolek <= 3) {
                $kolek1 = $saldo_pokok;
                $kolek2 = 0;
                $kolek3 = 0;
            } elseif ($kolek <= 5) {
                $kolek1 = 0;
                $kolek2 = $saldo_pokok;
                $kolek3 = 0;
            } else {
                $kolek1 = 0;
                $kolek2 = 0;
                $kolek3 = $saldo_pokok;
            }

            $sum_nunggak_pokok += $tunggakan_pokok;
            $sum_nunggak_jasa += $tunggakan_jasa;
            $sum_saldo_pokok += $saldo_pokok;
            $sum_saldo_jasa += $saldo_jasa;
            $sum_kolek1 += $kolek1;
            $sum_kolek2 += $kolek2;
            $sum_kolek3 += $kolek3;
        }

        $kolek_1 = $sum_kolek1 * 0 / 100;
        $kolek_2 = $sum_kolek2 * 50 / 100;
        $kolek_3 = $sum_kolek3 * 100 / 100;

        return [
            'nunggak_pokok' => $sum_nunggak_pokok,
            'nunggak_jasa' => $sum_nunggak_jasa,
            'saldo_pokok' => $sum_saldo_pokok,
            'saldo_jasa' => $sum_saldo_jasa,
            'sum_kolek' => ($kolek_1 + $kolek_2 + $kolek_3),
        ];
    }

    public function aset($tgl_kondisi)
    {
        $data = [
            'tahun' => explode('-', $tgl_kondisi)[0],
            'bulan' => explode('-', $tgl_kondisi)[1],
        ];

        $aset_produktif = 0;
        $aset_ekonomi = 0;
        $cadangan_piutang = 0;
        $rekening = Rekening::where(function ($query) use ($tgl_kondisi) {
            $query->whereNull('tgl_nonaktif')->orwhere('tgl_nonaktif', '>', $tgl_kondisi);
        })->where(function ($query) {
            $query->where('lev1', '1')->where('lev2', '1');
        })->with([
            'kom_saldo' => function ($query) use ($data) {
                $query->where('tahun', $data['tahun'])->where(function ($query) use ($data) {
                    $query->where('bulan', '0')->orwhere('bulan', $data['bulan']);
                });
            },
        ])->get();
        foreach ($rekening as $rek) {
            $saldo = $this->komSaldo($rek);
            $aset_produktif += $saldo;
            if ($rek->lev3 < '6') {
                $aset_ekonomi += $saldo;
            }
            if ($rek->lev3 == '4') {
                $cadangan_piutang += $saldo;
            }
        }

        return [
            'aset_ekonomi' => $aset_ekonomi,
            'aset_produktif' => $aset_produktif,
            'cadangan_piutang' => $cadangan_piutang * -1,
        ];
    }

    public function modal_awal($tgl_kondisi)
    {
        $data = [
            'tahun' => explode('-', $tgl_kondisi)[0],
            'bulan' => explode('-', $tgl_kondisi)[1],
        ];

        $rekening = Rekening::where(function ($query) {
            $query->where('kode_akun', '3.1.01.01')->orwhere('kode_akun', '3.1.01.02')->orwhere('kode_akun', '3.1.01.03');
        })->where(function ($query) use ($tgl_kondisi) {
            $query->whereNull('tgl_nonaktif')->orwhere('tgl_nonaktif', '>', $tgl_kondisi);
        })->with([
            'kom_saldo' => function ($query) use ($data) {
                $query->where('tahun', $data['tahun'])->where(function ($query) use ($data) {
                    $query->where('bulan', '0')->orwhere('bulan', $data['bulan']);
                });
            },
        ])->get();

        $modalawal = 0;
        foreach ($rekening as $rek) {
            $modalawal += $this->komSaldo($rek);
        }

        return $modalawal;
    }

    public function romawi(int $angka)
    {
        if ($angka < 1) {
            return '';
        }

        $angka = intval($angka);
        $result = '';

        $lookup = [
            'M' => 1000,
            'CM' => 900,
            'D' => 500,
            'CD' => 400,
            'C' => 100,
            'XC' => 90,
            'L' => 50,
            'XL' => 40,
            'X' => 10,
            'IX' => 9,
            'V' => 5,
            'IV' => 4,
            'I' => 1,
        ];

        foreach ($lookup as $roman => $value) {
            $matches = intval($angka / $value);
            $result .= str_repeat($roman, $matches);
            $angka = $angka % $value;
        }

        return $result;
    }

    public function arus_kas($kode, $tgl_kondisi, $jenis = 'Bulanan')
    {
        $tanggal = explode('-', $tgl_kondisi);
        $thn = $tanggal[0];
        $bln = $tanggal[1];
        $tgl = $tanggal[2];

        if ($jenis == 'Tahunan') {
            $tgl_awal = $thn.'-01-01';
        } elseif ($jenis == 'Bulanan') {
            $tgl_awal = $thn.'-'.$bln.'-01';
        } elseif ($jenis == 'Semester I') {
            $tgl_awal = $thn.'-01-01';
            $tgl_kondisi = $thn.'-06-30';
        } elseif ($jenis == 'Semester II') {
            $tgl_awal = $thn.'-07-01';
            $tgl_kondisi = $thn.'-12-31';
        } else {
            $tgl_awal = $tgl_kondisi;
        }

        $jumlah = 0;
        $kode_akun = explode('#', $kode);
        foreach ($kode_akun as $val => $ka) {
            $kode_rek = explode('~', $ka);
            $debit = $kode_rek[0];
            $kredit = end($kode_rek);

            $trx = Transaksi::where([
                ['rekening_debit', 'like', "$debit"],
                ['rekening_kredit', 'like', "$kredit"],
            ])->where([
                ['tgl_transaksi', '>=', $tgl_awal],
                ['tgl_transaksi', '<=', $tgl_kondisi],
            ])->sum('jumlah');

            $jumlah += $trx;
        }

        return $jumlah;
    }

    public function pph($tgl_kondisi, $jenis = 'Bulanan')
    {
        $tanggal = explode('-', $tgl_kondisi);
        $tahun = $tanggal[0];
        $bulan = $tanggal[1];
        $hari = $tanggal[2];

        $bulan_lalu = $bulan - 1;
        $tgl_lalu = date('Y-m-d', strtotime('-1 month', strtotime($tgl_kondisi)));

        $kode_akun = '5.4.01.01';
        $saldo = Rekening::where('kode_akun', $kode_akun)->where(function ($query) use ($tgl_kondisi) {
            $query->whereNull('tgl_nonaktif')->orwhere('tgl_nonaktif', '>', $tgl_kondisi);
        })->with([
            'kom_saldo' => function ($query) use ($tahun, $bulan, $bulan_lalu) {
                $query->where('tahun', $tahun)->where(function ($query) use ($bulan, $bulan_lalu) {
                    $query->where('bulan', $bulan_lalu)->orwhere('bulan', $bulan);
                });
            },
            'saldo' => function ($query) use ($tahun) {
                $query->where([
                    ['tahun', $tahun],
                    ['bulan', '0'],
                ]);
            },
        ])->first();

        $debit_bulan_ini = 0;
        $kredit_bulan_ini = 0;

        $debit_bulan_lalu = 0;
        $kredit_bulan_lalu = 0;
        foreach ($saldo->kom_saldo as $kom_saldo) {
            if ($kom_saldo->bulan == $bulan) {
                $debit_bulan_ini += floatval($kom_saldo->debit);
                $kredit_bulan_ini += floatval($kom_saldo->kredit);
            } else {
                if ($bulan == 1 || $jenis != 'Bulanan') {
                    $debit_bulan_lalu += 0;
                    $kredit_bulan_lalu += 0;
                } else {
                    $debit_bulan_lalu += floatval($kom_saldo->debit);
                    $kredit_bulan_lalu += floatval($kom_saldo->kredit);
                }
            }
        }

        $debit_awal = 0;
        $kredit_awal = 0;
        if ($saldo->saldo) {
            $debit_awal = $saldo->saldo->debit;
            $kredit_awal = $saldo->saldo->kredit;
        }

        $saldo_awal = $debit_awal - $kredit_awal;
        $saldo_bulan_ini = $saldo_awal + ($debit_bulan_ini - $kredit_bulan_ini);
        $saldo_bulan_lalu = $saldo_awal + ($debit_bulan_lalu - $kredit_bulan_lalu);

        return [
            'bulan_lalu' => $saldo_bulan_lalu,
            'bulan_ini' => $saldo_bulan_ini,
        ];
    }

    public function laporan_laba_rugi($tgl_kondisi, $jenis = 'Bulanan')
    {
        $tanggal = explode('-', $tgl_kondisi);
        $tahun = $tanggal[0];
        $bulan = $tanggal[1];
        $hari = $tanggal[2];

        $bulan_lalu = $bulan - 1;
        $tgl_lalu = date('Y-m-d', strtotime('-1 month', strtotime($tgl_kondisi)));

        $akun2 = AkunLevel2::where('lev1', '4')->orwhere('lev1', '5')->with([
            'rek' => function ($query) use ($tgl_kondisi) {
                $query->whereNull('tgl_nonaktif')->orwhere('tgl_nonaktif', '>', $tgl_kondisi);
            },
            'rek.kom_saldo' => function ($query) use ($tahun, $bulan, $bulan_lalu, $hari) {
                if ($bulan == '1' && $hari == '1') {
                    $query->where([
                        ['tahun', $tahun],
                        ['bulan', '0'],
                    ]);
                } else {
                    $query->where('tahun', $tahun)->where(function ($query) use ($bulan, $bulan_lalu) {
                        $query->where('bulan', $bulan_lalu)->orwhere('bulan', $bulan);
                    });
                }
            },
            'rek.saldo' => function ($query) use ($tahun) {
                $query->where([
                    ['tahun', $tahun],
                    ['bulan', '0'],
                ]);
            },
        ])->orderBy('kode_akun', 'ASC')->get();

        $pendapatan = [];
        $beban = [];
        $pendapatan_non_ops = [];
        $beban_non_ops = [];
        foreach ($akun2 as $akn2) {
            $data = [];
            foreach ($akn2->rek as $rek) {
                $debit_bulan_ini = 0;
                $kredit_bulan_ini = 0;

                $debit_bulan_lalu = 0;
                $kredit_bulan_lalu = 0;
                foreach ($rek->kom_saldo as $kom_saldo) {
                    if ($kom_saldo->bulan == $bulan) {
                        $debit_bulan_ini += floatval($kom_saldo->debit);
                        $kredit_bulan_ini += floatval($kom_saldo->kredit);
                    } else {
                        if ($bulan == 1 || $jenis != 'Bulanan') {
                            $debit_bulan_lalu += 0;
                            $kredit_bulan_lalu += 0;
                        } else {
                            $debit_bulan_lalu += floatval($kom_saldo->debit);
                            $kredit_bulan_lalu += floatval($kom_saldo->kredit);
                        }
                    }
                }

                $debit_awal = 0;
                $kredit_awal = 0;
                if ($rek->saldo) {
                    $debit_awal = floatval($rek->saldo->debit);
                    $kredit_awal = floatval($rek->saldo->kredit);
                }

                $saldo_awal = $debit_awal - $kredit_awal;
                $saldo_bulan_ini = $saldo_awal + ($debit_bulan_ini - $kredit_bulan_ini);
                $saldo_bulan_lalu = $saldo_awal + ($debit_bulan_lalu - $kredit_bulan_lalu);
                if ($rek->lev1 == 4) {
                    $saldo_awal = $kredit_awal - $debit_awal;
                    $saldo_bulan_ini = $saldo_awal + ($kredit_bulan_ini - $debit_bulan_ini);
                    $saldo_bulan_lalu = $saldo_awal + ($kredit_bulan_lalu - $debit_bulan_lalu);
                }

                $data[$rek->kode_akun] = [
                    'kode_akun' => $rek->kode_akun,
                    'nama_akun' => $rek->nama_akun,
                    'saldo' => $saldo_bulan_ini,
                    'saldo_bln_lalu' => $saldo_bulan_lalu,
                ];
            }

            // Pendapatan
            if ($akn2->lev1 == '4' && $akn2->lev2 == '1') {
                $pendapatan[$akn2->lev2] = [
                    'kode_akun' => $akn2->kode_akun,
                    'nama_akun' => $akn2->nama_akun,
                    'rek' => $data,
                ];
            }

            // Beban
            if ($akn2->lev1 == '5' && ($akn2->lev2 == '1' || $akn2->lev2 == '2')) {
                $beban[$akn2->lev2] = [
                    'kode_akun' => $akn2->kode_akun,
                    'nama_akun' => $akn2->nama_akun,
                    'rek' => $data,
                ];
            }

            // Pendapatan Non Operasional
            if ($akn2->lev1 == '4' && ($akn2->lev2 == '2' || $akn2->lev2 == '3')) {
                $pendapatan_non_ops[$akn2->lev2] = [
                    'kode_akun' => $akn2->kode_akun,
                    'nama_akun' => $akn2->nama_akun,
                    'rek' => $data,
                ];
            }

            // Beban Non Operasional
            if ($akn2->lev1 == '5' && $akn2->lev2 == '3') {
                $beban_non_ops[$akn2->lev2] = [
                    'kode_akun' => $akn2->kode_akun,
                    'nama_akun' => $akn2->nama_akun,
                    'rek' => $data,
                ];
            }
        }

        return [
            'pendapatan' => $pendapatan,
            'beban' => $beban,
            'pendapatan_non_ops' => $pendapatan_non_ops,
            'beban_non_ops' => $beban_non_ops,
        ];
    }

    public function rekapPembagianLabaDesa($kodeDesa, $tahunLaporan): array
    {
        $kodeDesa = collect($kodeDesa)->all();

        return $this->rekapPembagianLaba($kodeDesa, $tahunLaporan, $kodeDesa, fn ($saldo) => $saldo->kode_akun);
    }

    public function rekapPembagianLabaKec($kdKec, $tahunLaporan): array
    {
        return $this->rekapPembagianLaba([$kdKec], $tahunLaporan, range(1, 6), fn ($saldo) => (int) substr($saldo->id, -1));
    }

    private function rekapPembagianLaba(array $kodeAkun, $tahunLaporan, array $kelompok, callable $kunci): array
    {
        $rekap = array_fill_keys($kelompok, [
            'sampai_tahun_lalu' => 0,
            'tahun_terakhir' => 0,
            'total' => 0,
        ]);
        $saldoAwal = Saldo::whereIn('kode_akun', $kodeAkun)
            ->where('bulan', 0)
            ->where('tahun', '<=', $tahunLaporan)
            ->orderBy('tahun')->orderBy('id')
            ->get(['id', 'kode_akun', 'tahun', 'kredit']);

        foreach ($saldoAwal as $saldo) {
            $key = $kunci($saldo);
            if (! isset($rekap[$key])) {
                continue;
            }

            $tahunAlokasi = $saldo->tahun - 1;
            $kolom = $tahunAlokasi == $tahunLaporan - 1 ? 'tahun_terakhir' : 'sampai_tahun_lalu';
            $rekap[$key][$kolom] += (float) $saldo->kredit;
            $rekap[$key]['total'] = $rekap[$key]['sampai_tahun_lalu'] + $rekap[$key]['tahun_terakhir'];
        }

        return $rekap;
    }

    public function sumPembagianLabaDesa($desa)
    {
        $saldo_debit = 0;
        $saldo_kredit = 0;
        foreach ($desa->saldo as $saldo) {
            $saldo_debit += floatval($saldo->debit);
            $saldo_kredit += floatval($saldo->kredit);
        }

        return [
            'debit' => $saldo_debit,
            'kredit' => $saldo_kredit,
        ];
    }

    /**
     * Mengumpulkan data parameter keuangan untuk laporan PTK_POJK.
     * - Total Aset, Liabilitas, Ekuitas, Kas, Liabilitas Lancar, dll.
     * - Data kolektibilitas POJK 5 tingkat (Lancar, DPK, KL, Diragukan, Macet).
     * - Outstanding, NPL Neto, PPAP Wajib Minimum, dll.
     */
    public function ptkPojkData($tgl_kondisi)
    {
        $pecah = explode('-', $tgl_kondisi);
        $thn = $pecah[0];
        $bln = $pecah[1];

        $data_saldo = [
            'tahun' => $thn,
            'bulan' => $bln,
        ];

        $rekening_aktif = Rekening::where(function ($query) use ($tgl_kondisi) {
            $query->whereNull('tgl_nonaktif')->orwhere('tgl_nonaktif', '>', $tgl_kondisi);
        })->where(function ($query) {
            $query->where('lev1', '<=', '3');
        })->with([
            'kom_saldo' => function ($query) use ($data_saldo) {
                $query->where('tahun', $data_saldo['tahun'])->where(function ($query) use ($data_saldo) {
                    $query->where('bulan', '0')->orwhere('bulan', $data_saldo['bulan']);
                });
            },
        ])->get();

        $total_aset = 0;
        $total_liabilitas = 0;
        $total_ekuitas = 0;
        $kas_setara_kas = 0;
        $liabilitas_lancar = 0;
        $piutang_pinjaman = 0;
        $cadangan_piutang = 0;
        $modal_disetor = 0;

        foreach ($rekening_aktif as $rek) {
            $saldo = $this->komSaldo($rek);
            $lev1 = (int) $rek->lev1;
            $lev2 = (int) $rek->lev2;
            $lev3 = (int) $rek->lev3;
            $lev4 = (int) $rek->lev4;

            if ($lev1 === 1) {
                $total_aset += $saldo;
                if ($lev2 === 1 && in_array($lev3, [1, 2], true)) {
                    $kas_setara_kas += $saldo;
                }
                if ($lev2 === 1 && $lev3 === 3) {
                    $piutang_pinjaman += $saldo;
                }
                if ($lev2 === 1 && $lev3 === 4) {
                    $cadangan_piutang += $saldo;
                }
            } elseif ($lev1 === 2) {
                $total_liabilitas += $saldo;
                if ($lev2 === 1) {
                    $liabilitas_lancar += $saldo;
                }
            } elseif ($lev1 === 3) {
                $total_ekuitas += $saldo;
                if ($lev2 === 1 && $lev3 === 1) {
                    $modal_disetor += $saldo;
                }
            }
        }

        $cadangan_piutang_positif = abs($cadangan_piutang);

        return [
            'total_aset' => $total_aset,
            'total_liabilitas' => $total_liabilitas,
            'total_ekuitas' => $total_ekuitas,
            'kas_setara_kas' => $kas_setara_kas,
            'liabilitas_lancar' => $liabilitas_lancar,
            'piutang_pinjaman' => $piutang_pinjaman,
            'cadangan_piutang' => $cadangan_piutang_positif,
            'modal_disetor' => $modal_disetor,
        ];
    }

    /**
     * Menghitung kolektibilitas POJK (Lancar/DPK/KL/Diragukan/Macet)
     * dari tabel PinjamanKelompok (semua jenis pinjaman) menggunakan
     * pattern kolektibilitas existing (angsuran_ke vs target).
     *
     * Return: array dengan 'kolek_items', 'sum_kolek_total',
     *                  'npl_neto', 'ppap_wajib_minimum', 'outstanding_pinjaman'.
     */
    public function ptkPojkKolek($tgl_kondisi)
    {
        $kolek_items = [
            ['nama' => 'Lancar', 'prosentase' => 0],
            ['nama' => 'Dalam Perhatian Khusus', 'prosentase' => 5],
            ['nama' => 'Kurang Lancar', 'prosentase' => 15],
            ['nama' => 'Diragukan', 'prosentase' => 50],
            ['nama' => 'Macet', 'prosentase' => 100],
        ];
        $sum_kolek_total = array_fill(0, count($kolek_items), 0);

        $pecah = explode('-', $tgl_kondisi);
        $thn = $pecah[0];

        $pinjaman_kelompok = PinjamanKelompok::where('sistem_angsuran', '!=', '12')
            ->where(function ($query) use ($tgl_kondisi, $thn) {
                $query->where([
                    ['status', 'A'],
                    ['tgl_cair', '<=', $tgl_kondisi],
                ])->orwhere([
                    ['status', 'L'],
                    ['tgl_cair', '<=', $tgl_kondisi],
                    ['tgl_lunas', '>=', "$thn-01-01"],
                ])->orwhere([
                    ['status', 'L'],
                    ['tgl_lunas', '<=', $tgl_kondisi],
                    ['tgl_lunas', '>=', "$thn-01-01"],
                ])->orwhere([
                    ['status', 'R'],
                    ['tgl_cair', '<=', $tgl_kondisi],
                    ['tgl_lunas', '>=', "$thn-01-01"],
                ])->orwhere([
                    ['status', 'R'],
                    ['tgl_lunas', '<=', $tgl_kondisi],
                    ['tgl_lunas', '>=', "$thn-01-01"],
                ])->orwhere([
                    ['status', 'H'],
                    ['tgl_cair', '<=', $tgl_kondisi],
                    ['tgl_lunas', '>=', "$thn-01-01"],
                ])->orwhere([
                    ['status', 'H'],
                    ['tgl_lunas', '<=', $tgl_kondisi],
                    ['tgl_lunas', '>=', "$thn-01-01"],
                ]);
            })->with([
                'saldo' => function ($query) use ($tgl_kondisi) {
                    $query->where('tgl_transaksi', '<=', $tgl_kondisi);
                },
                'target' => function ($query) use ($tgl_kondisi) {
                    $query->where('jatuh_tempo', '<=', $tgl_kondisi);
                },
            ])->get();

        $outstanding = 0;
        $npl_neto = 0;
        $ppap_wajib_minimum = 0;

        foreach ($pinjaman_kelompok as $pinkel) {
            $saldo_pokok = $pinkel->alokasi;
            $sum_pokok = 0;
            if ($pinkel->saldo) {
                $saldo_pokok = $pinkel->saldo->saldo_pokok;
                $sum_pokok = $pinkel->saldo->sum_pokok;
            }

            $target_pokok = 0;
            $wajib_pokok = 0;
            $angsuran_ke = 0;
            if ($pinkel->target) {
                $target_pokok = $pinkel->target->target_pokok;
                $wajib_pokok = $pinkel->target->wajib_pokok;
                $angsuran_ke = $pinkel->target->angsuran_ke;
            }

            // Rumus paralel dengan ptkPojkKolekDetail(): tunggakan = target - sum_pokok
            // (seharusnya dibayar sesuai rencana angsuran - sudah dibayar riil)
            $tunggakan_pokok = $target_pokok - $sum_pokok;
            if ($tunggakan_pokok < 0) {
                $tunggakan_pokok = 0;
            }

            if ($pinkel->tgl_lunas <= $tgl_kondisi && in_array($pinkel->status, ['L', 'R', 'H'], true)) {
                $tunggakan_pokok = 0;
                $saldo_pokok = 0;
            }

            $tgl_cair = new \DateTime($pinkel->tgl_cair);
            $tgl_kond = new \DateTime($tgl_kondisi);
            $diff = $tgl_kond->diff($tgl_cair);
            $selisih_bulan = ($diff->y * 12) + $diff->m;

            $rasio_tunggakan = $wajib_pokok > 0 ? ($tunggakan_pokok / $wajib_pokok) : 0;
            $bulan_tunggak = round($rasio_tunggakan + ($selisih_bulan - $angsuran_ke));

            if ($saldo_pokok == 0) {
                $bulan_tunggak = 0;
            }

            if ($bulan_tunggak <= 3) {
                $kategori = 0;
            } elseif ($bulan_tunggak <= 6) {
                $kategori = 1;
            } elseif ($bulan_tunggak <= 9) {
                $kategori = 2;
            } elseif ($bulan_tunggak <= 12) {
                $kategori = 3;
            } else {
                $kategori = 4;
            }

            $sum_kolek_total[$kategori] += $saldo_pokok;
            $outstanding += $saldo_pokok;

            if ($kategori >= 2) {
                $npl_neto += $saldo_pokok;
            }
            $prosentase = $kolek_items[$kategori]['prosentase'];
            if ($prosentase > 0) {
                $ppap_wajib_minimum += $saldo_pokok * ($prosentase / 100);
            }
        }

        return [
            'kolek_items' => $kolek_items,
            'sum_kolek_total' => $sum_kolek_total,
            'npl_neto' => $npl_neto,
            'ppap_wajib_minimum' => $ppap_wajib_minimum,
            'outstanding_pinjaman' => $outstanding,
        ];
    }

    /**
     * Menghasilkan daftar detail pinjaman yang diklasifikasikan ke 5 kolektibilitas
     * POJK (Lancar/DPK/KL/Diragukan/Macet). Dipakai untuk lampiran kolektibilitas
     * pada laporan PTK_POJK.
     *
     * Urutan/struktur data mengikuti laporan kolektibilitas DBM versi klasik
     * (kolek_kelompok): per jenis produk pinjaman (JPP) -> per desa -> per kelompok,
     * lengkap dengan subtotal per desa ("Jumlah {desa}") dan total per JPP.
     *
     * Return: array [
     *   'detail' => [ ['nama_jpp' => ..., 'desa' => [ ['nama_desa', 'kode_desa', 'sebutan_desa', 'rows' => [...], 'tot' => [...], 'jpp_tot' => ... ] ] ], ... ],
     *   'total'  => [alokasi, saldo, kolek1..kolek5],
     * ]
     */
    public function ptkPojkKolekDetail($tgl_kondisi)
    {
        $pecah = explode('-', $tgl_kondisi);
        $thn = $pecah[0];

        $pinjaman_kelompok = PinjamanKelompok::where('sistem_angsuran', '!=', '12')
            ->with([
                'kelompok' => function ($query) {
                    $query->select('id', 'nama_kelompok', 'desa', 'ketua');
                },
                'kelompok.d' => function ($query) {
                    $query->select('kd_desa', 'nama_desa', 'kode_desa', 'sebutan');
                },
                'kelompok.d.sebutan_desa' => function ($query) {
                    $query->select('id', 'sebutan_desa');
                },
                'jpp' => function ($query) {
                    $query->select('id', 'nama_jpp', 'lokasi');
                },
                'saldo' => function ($query) use ($tgl_kondisi) {
                    $query->where('tgl_transaksi', '<=', $tgl_kondisi);
                },
                'target' => function ($query) use ($tgl_kondisi) {
                    $query->where('jatuh_tempo', '<=', $tgl_kondisi);
                },
                'pinjaman_anggota',
                'pinjaman_anggota.anggota',
            ])
            ->where(function ($query) use ($tgl_kondisi, $thn) {
                $query->where([
                    ['status', 'A'],
                    ['tgl_cair', '<=', $tgl_kondisi],
                ])->orwhere([
                    ['status', 'L'],
                    ['tgl_cair', '<=', $tgl_kondisi],
                    ['tgl_lunas', '>=', "$thn-01-01"],
                ])->orwhere([
                    ['status', 'L'],
                    ['tgl_lunas', '<=', $tgl_kondisi],
                    ['tgl_lunas', '>=', "$thn-01-01"],
                ])->orwhere([
                    ['status', 'R'],
                    ['tgl_cair', '<=', $tgl_kondisi],
                    ['tgl_lunas', '>=', "$thn-01-01"],
                ])->orwhere([
                    ['status', 'R'],
                    ['tgl_lunas', '<=', $tgl_kondisi],
                    ['tgl_lunas', '>=', "$thn-01-01"],
                ])->orwhere([
                    ['status', 'H'],
                    ['tgl_cair', '<=', $tgl_kondisi],
                    ['tgl_lunas', '>=', "$thn-01-01"],
                ])->orwhere([
                    ['status', 'H'],
                    ['tgl_lunas', '<=', $tgl_kondisi],
                    ['tgl_lunas', '>=', "$thn-01-01"],
                ]);
            })
            ->orderBy('tgl_cair', 'ASC')
            ->get();

        $detail_per_jpp = [];
        $tot = [
            'alokasi' => 0, 'saldo' => 0,
            'kolek1' => 0, 'kolek2' => 0, 'kolek3' => 0, 'kolek4' => 0, 'kolek5' => 0,
        ];

        foreach ($pinjaman_kelompok as $pinkel) {
            $saldo_pokok = $pinkel->alokasi;
            $saldo_jasa = $pinkel->pros_jasa > 0 ? $pinkel->alokasi * ($pinkel->pros_jasa / 100) : 0;
            $sum_pokok = 0;
            $sum_jasa = 0;
            if ($pinkel->saldo) {
                $sum_pokok = $pinkel->saldo->sum_pokok;
                $sum_jasa = $pinkel->saldo->sum_jasa;
                $saldo_pokok = $pinkel->saldo->saldo_pokok;
                $saldo_jasa = $pinkel->saldo->saldo_jasa;
            }
            if ($saldo_jasa < 0) {
                $saldo_jasa = 0;
            }

            $target_pokok = 0;
            $target_jasa = 0;
            $wajib_pokok = 0;
            $wajib_jasa = 0;
            $angsuran_ke = 0;
            if ($pinkel->target) {
                $target_pokok = $pinkel->target->target_pokok;
                $target_jasa = $pinkel->target->target_jasa;
                $wajib_pokok = $pinkel->target->wajib_pokok;
                $wajib_jasa = $pinkel->target->wajib_jasa;
                $angsuran_ke = $pinkel->target->angsuran_ke;
            }

            $tunggakan_pokok = $target_pokok - $sum_pokok;
            if ($tunggakan_pokok < 0) {
                $tunggakan_pokok = 0;
            }
            $tunggakan_jasa = $target_jasa - $sum_jasa;
            if ($tunggakan_jasa < 0) {
                $tunggakan_jasa = 0;
            }

            $pross = $pinkel->alokasi > 0 ? ($saldo_pokok / $pinkel->alokasi) : 0;

            if ($pinkel->tgl_lunas <= $tgl_kondisi && in_array($pinkel->status, ['L', 'R', 'H'], true)) {
                $tunggakan_pokok = 0;
                $tunggakan_jasa = 0;
                $saldo_pokok = 0;
                $saldo_jasa = 0;
            }

            $tgl_angsur = $tgl_kondisi;
            if ($pinkel->target) {
                $tgl_angsur = $pinkel->target->jatuh_tempo;
            }
            $tgl_akhir = new \DateTime($tgl_kondisi);
            if ($saldo_pokok == 0) {
                $tgl_akhir = new \DateTime($tgl_angsur);
            }
            $tgl_awal = new \DateTime($pinkel->tgl_cair);
            $selisih = $tgl_akhir->diff($tgl_awal);
            $selisih_bulan = ($selisih->y * 12) + $selisih->m;

            $_kolek = 0;
            if ($wajib_pokok != '0') {
                $_kolek = $tunggakan_pokok / $wajib_pokok;
            }
            $bulan_tunggak = round($_kolek + ($selisih_bulan - $angsuran_ke));
            if ($saldo_pokok == 0) {
                $bulan_tunggak = 0;
            }

            if ($bulan_tunggak <= 3) {
                $kategori = 1;
            } elseif ($bulan_tunggak <= 6) {
                $kategori = 2;
            } elseif ($bulan_tunggak <= 9) {
                $kategori = 3;
            } elseif ($bulan_tunggak <= 12) {
                $kategori = 4;
            } else {
                $kategori = 5;
            }

            $nama_kelompok = $pinkel->kelompok ? $pinkel->kelompok->nama_kelompok : '-';
            $desa = $pinkel->kelompok ? $pinkel->kelompok->d : null;
            $kd_desa = $desa ? $desa->kd_desa : '0';
            $kode_desa = $desa ? $desa->kode_desa : '';
            $nama_desa = $desa ? $desa->nama_desa : '-';
            $sebutan_desa = ($desa && $desa->sebutan_desa) ? $desa->sebutan_desa->sebutan_desa : 'Desa';
            $nama_jpp = $pinkel->jpp ? $pinkel->jpp->nama_jpp : '-';

            $anggota_list = [];
            if ($pinkel->pinjaman_anggota) {
                foreach ($pinkel->pinjaman_anggota as $pa) {
                    if ($pa->anggota) {
                        $anggota_list[] = [
                            'nama' => $pa->anggota->nama ?? ($pa->anggota->nama_anggota ?? '-'),
                            'nia' => $pa->anggota->id ?? $pa->nia,
                        ];
                    }
                }
            }

            $row = [
                'id' => $pinkel->id,
                'tgl_cair' => $pinkel->tgl_cair,
                'nama_jpp' => $nama_jpp,
                'nama_kelompok' => $nama_kelompok,
                'kd_desa' => $kd_desa,
                'kode_desa' => $kode_desa,
                'nama_desa' => $nama_desa,
                'sebutan_desa' => $sebutan_desa,
                'alokasi' => (float) $pinkel->alokasi,
                'saldo_pokok' => (float) $saldo_pokok,
                'pross' => $pross,
                'tunggakan_pokok' => (float) $tunggakan_pokok,
                'tunggakan_jasa' => (float) $tunggakan_jasa,
                'bulan_tunggak' => (int) $bulan_tunggak,
                'kategori' => $kategori,
                'kategori_label' => [1 => 'Lancar', 2 => 'DPK', 3 => 'KL', 4 => 'Diragukan', 5 => 'Macet'][$kategori],
                'status_pinjaman' => $pinkel->status,
                'anggota' => $anggota_list,
            ];

            // Struktur: JPP -> desa -> rows kelompok
            if (! isset($detail_per_jpp[$pinkel->jenis_pp])) {
                $detail_per_jpp[$pinkel->jenis_pp] = [
                    'nama_jpp' => $nama_jpp,
                    'desa' => [],
                    'tot' => [
                        'alokasi' => 0, 'saldo' => 0,
                        'kolek1' => 0, 'kolek2' => 0, 'kolek3' => 0, 'kolek4' => 0, 'kolek5' => 0,
                    ],
                ];
            }
            if (! isset($detail_per_jpp[$pinkel->jenis_pp]['desa'][$kd_desa])) {
                $detail_per_jpp[$pinkel->jenis_pp]['desa'][$kd_desa] = [
                    'kd_desa' => $kd_desa,
                    'kode_desa' => $kode_desa,
                    'nama_desa' => $nama_desa,
                    'sebutan_desa' => $sebutan_desa,
                    'rows' => [],
                    'tot' => [
                        'alokasi' => 0, 'saldo' => 0,
                        'kolek1' => 0, 'kolek2' => 0, 'kolek3' => 0, 'kolek4' => 0, 'kolek5' => 0,
                    ],
                ];
            }

            $key = 'kolek'.$kategori;

            $detail_per_jpp[$pinkel->jenis_pp]['desa'][$kd_desa]['rows'][] = $row;
            $detail_per_jpp[$pinkel->jenis_pp]['desa'][$kd_desa]['tot']['alokasi'] += (float) $pinkel->alokasi;
            $detail_per_jpp[$pinkel->jenis_pp]['desa'][$kd_desa]['tot']['saldo'] += (float) $saldo_pokok;
            $detail_per_jpp[$pinkel->jenis_pp]['desa'][$kd_desa]['tot'][$key] += (float) $saldo_pokok;

            $detail_per_jpp[$pinkel->jenis_pp]['tot']['alokasi'] += (float) $pinkel->alokasi;
            $detail_per_jpp[$pinkel->jenis_pp]['tot']['saldo'] += (float) $saldo_pokok;
            $detail_per_jpp[$pinkel->jenis_pp]['tot'][$key] += (float) $saldo_pokok;

            $tot['alokasi'] += (float) $pinkel->alokasi;
            $tot['saldo'] += (float) $saldo_pokok;
            $tot[$key] += (float) $saldo_pokok;
        }

        // urutkan desa by kode_desa, sama seperti orderBy desa pada kolek kelompok
        foreach ($detail_per_jpp as &$jppItem) {
            uasort($jppItem['desa'], function ($a, $b) {
                return [$a['kode_desa'], $a['nama_desa']] <=> [$b['kode_desa'], $b['nama_desa']];
            });
            $jppItem['desa'] = array_values($jppItem['desa']);
        }
        unset($jppItem);

        return [
            'detail' => array_values($detail_per_jpp),
            'total' => $tot,
        ];
    }
}
