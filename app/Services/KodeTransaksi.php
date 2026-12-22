<?php

namespace App\Services;

use App\Models\Transaksi;
use Illuminate\Database\Connection;
use RuntimeException;
use Throwable;

/**
 * Generator kode transaksi: `yy` (2 digit tahun) + 4 digit urutan tahunan.
 *
 * - Urutan mulai 0001 setiap tahun dan reset saat tahun berganti.
 * - Satu aksi bisnis memakai satu kode untuk seluruh baris transaksi yang
 *   dihasilkannya (pakai untukAksi() / buat() / insert()).
 * - Pada MySQL/MariaDB kode dihitung sambil memegang advisory lock (GET_LOCK)
 *   sampai aksi selesai/commit sehingga dua request bersamaan tidak mendapat
 *   urutan yang sama. Koneksi lain menunggu lock, lalu membaca ulang max kode.
 */
class KodeTransaksi
{
    private const LOCK_TIMEOUT_SECONDS = 5;

    private const MAX_URUTAN = 9999;

    /** @var array<int, array{connection: Connection, name: ?string}> */
    private static array $kunciAktif = [];

    /**
     * Jalankan aksi bisnis dengan satu kode transaksi untuk semua baris yang
     * dihasilkan di dalam callback (termasuk transaksi DB di dalamnya).
     *
     * @param  callable(string):mixed  $aksi
     */
    public static function untukAksi(callable $aksi, ?int $tahun = null): mixed
    {
        $kode = self::mulai($tahun);

        try {
            return $aksi($kode);
        } finally {
            self::selesai();
        }
    }

    /**
     * Ambil kode berikutnya dan pegang lock sampai selesai() dipanggil.
     * Gunakan untuk aksi dengan transaksi DB manual (beginTransaction/commit).
     * Panggil mulai() SEBELUM transaksi DB dimulai agar pembacaan max kode
     * memakai snapshot terbaru.
     */
    public static function mulai(?int $tahun = null): string
    {
        $tahun = $tahun ?? (int) now()->format('Y');
        $prefix = self::prefixTahun($tahun);

        $model = new Transaksi();
        $table = $model->getTable();
        $connection = $model->getConnection();

        $lockName = null;
        if (self::memakaiAdvisoryLock($connection)) {
            $lockName = 'sidbm_kode_trx_'.sha1($connection->getName().'|'.$table.'|'.$prefix);
            $hasil = $connection->selectOne(
                'SELECT GET_LOCK(?, ?) AS dapat',
                [$lockName, self::LOCK_TIMEOUT_SECONDS]
            );

            if ((int) ($hasil->dapat ?? 0) !== 1) {
                throw new RuntimeException('Generator kode transaksi gagal memperoleh lock untuk tabel '.$table.'.');
            }
        }

        try {
            $kode = self::hitungKodeBerikutnya($connection, $table, $prefix);
        } catch (Throwable $e) {
            if ($lockName !== null) {
                self::lepasLock($connection, $lockName);
            }

            throw $e;
        }

        self::$kunciAktif[] = ['connection' => $connection, 'name' => $lockName];

        return $kode;
    }

    /**
     * Lepas lock milik mulai() terakhir.
     */
    public static function selesai(): void
    {
        $kunci = array_pop(self::$kunciAktif);

        if ($kunci === null) {
            return;
        }

        if ($kunci['name'] !== null) {
            self::lepasLock($kunci['connection'], $kunci['name']);
        }
    }

    /**
     * Buat satu baris transaksi dengan kode berikutnya.
     */
    public static function buat(array $data, ?int $tahun = null): Transaksi
    {
        return self::untukAksi(function (string $kode) use ($data) {
            $data['kode'] = $kode;

            Transaksi::create($data);

            return Transaksi::where('kode', $kode)->orderByDesc('idt')->firstOrFail();
        }, $tahun);
    }

    /**
     * Insert banyak baris transaksi (satu aksi bisnis) dengan kode yang sama.
     */
    public static function insert(array $baris, ?int $tahun = null): bool
    {
        if (empty($baris)) {
            return true;
        }

        return self::untukAksi(function (string $kode) use ($baris) {
            $baris = array_values($baris);
            foreach ($baris as &$row) {
                $row['kode'] = $kode;
            }
            unset($row);

            return Transaksi::insert($baris);
        }, $tahun);
    }

    public static function prefixTahun(int $tahun): string
    {
        return str_pad((string) ($tahun % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function hitungKodeBerikutnya(Connection $connection, string $table, string $prefix): string
    {
        // Query builder langsung (bukan Eloquent) agar baris soft-deleted tetap
        // dihitung sehingga kode lama tidak pernah dipakai ulang.
        $terakhir = $connection->table($table)
            ->where('kode', 'like', $prefix.'%')
            ->max('kode');

        $maxUrut = 0;
        if ($terakhir !== null) {
            $suffix = substr((string) $terakhir, strlen($prefix));
            if (strlen($suffix) === 4 && ctype_digit($suffix)) {
                $maxUrut = (int) $suffix;
            } else {
                // Data manual dengan format menyimpang: pindai hanya kode valid.
                $semua = $connection->table($table)
                    ->where('kode', 'like', $prefix.'%')
                    ->pluck('kode');

                foreach ($semua as $kode) {
                    $kode = (string) $kode;
                    if (strlen($kode) === 6 && substr($kode, 0, 2) === $prefix && ctype_digit(substr($kode, 2))) {
                        $maxUrut = max($maxUrut, (int) substr($kode, 2));
                    }
                }
            }
        }

        $urut = $maxUrut + 1;
        if ($urut > self::MAX_URUTAN) {
            throw new RuntimeException('Urutan kode transaksi tahun '.$prefix.' melebihi 9999.');
        }

        return $prefix.str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
    }

    private static function memakaiAdvisoryLock(Connection $connection): bool
    {
        return in_array($connection->getDriverName(), ['mysql', 'mariadb'], true);
    }

    private static function lepasLock(Connection $connection, string $lockName): void
    {
        try {
            $connection->selectOne('SELECT RELEASE_LOCK(?) AS lepas', [$lockName]);
        } catch (Throwable $e) {
            // Lock akan lepas sendiri saat koneksi ditutup; jangan menutupi
            // exception asli dari aksi.
        }
    }
}
