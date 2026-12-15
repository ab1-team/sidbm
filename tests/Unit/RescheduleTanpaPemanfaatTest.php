<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Kunci perilaku: rescheduling TIDAK membawa anggota pemanfaat ke pinjaman baru.
 *
 * Kebutuhan bisnis: setelah rescheduling, pinjaman hasil jadwal ulang berdiri di
 * level kelompok saja. Anggota pemanfaat lama tetap tercatat pada pinjaman lama
 * (status R) sebagai riwayat, tidak diduplikasi ke pinjaman baru.
 *
 * Latar belakang: commit 33739647 menambahkan blok yang membagi alokasi pinjaman
 * baru secara rata ke seluruh `pinjaman_anggota_lama` lalu meng-insert baris baru
 * dengan `id_pinkel = $pinjaman->id`. Test ini menjaga agar blok tersebut tidak
 * kembali masuk tanpa keputusan bisnis eksplisit.
 *
 * Sengaja extends PHPUnit\Framework\TestCase (bukan TestCase Laravel): hanya
 * membaca berkas sumber, tidak menyentuh database.
 */
class RescheduleTanpaPemanfaatTest extends TestCase
{
    private string $source;

    private string $metode;

    protected function setUp(): void
    {
        $path = dirname(__DIR__, 2).'/app/Http/Controllers/PinjamanKelompokController.php';
        $this->assertFileExists($path);
        $this->source = file_get_contents($path);

        $reflection = new ReflectionMethod(
            'App\Http\Controllers\PinjamanKelompokController',
            'rescedule'
        );

        $lines = file($path);
        $this->metode = implode('', array_slice(
            $lines,
            $reflection->getStartLine() - 1,
            $reflection->getEndLine() - $reflection->getStartLine() + 1
        ));
    }

    public function test_rescedule_tidak_membuat_pinjaman_anggota_baru(): void
    {
        $this->assertDoesNotMatchRegularExpression(
            '/PinjamanAnggota::insert\s*\(/',
            $this->metode,
            'rescedule() tidak boleh meng-insert PinjamanAnggota baru untuk pinjaman hasil rescheduling.'
        );

        $this->assertDoesNotMatchRegularExpression(
            '/PinjamanAnggota::create\s*\(/',
            $this->metode,
            'rescedule() tidak boleh membuat PinjamanAnggota baru lewat create().'
        );

        // Tidak boleh ada perulangan yang menyalin anggota lama ke pinjaman baru.
        $this->assertDoesNotMatchRegularExpression(
            '/foreach\s*\(\s*\$pinjaman_anggota_lama/',
            $this->metode,
            'rescedule() tidak boleh menyalin baris pinjaman_anggota_lama ke pinjaman baru.'
        );
    }

    public function test_rescedule_tetap_menutup_pinjaman_anggota_lama(): void
    {
        // Riwayat pemanfaat lama tetap harus ditutup (status R), bukan dihapus.
        $this->assertMatchesRegularExpression(
            '/PinjamanAnggota::whereIn\([^;]*?\)->update\(/s',
            $this->metode,
            'rescedule() wajib menutup pinjaman_anggota lama (status R) agar riwayat tetap utuh.'
        );

        $this->assertMatchesRegularExpression(
            "/'status'\s*=>\s*'R'/",
            $this->metode,
            'Status pinjaman anggota lama harus R (rescheduled).'
        );

        $this->assertDoesNotMatchRegularExpression(
            '/PinjamanAnggota::where\([^;]*?\)->delete\(/s',
            $this->metode,
            'Pinjaman anggota lama TIDAK boleh dihapus — hanya ditutup sebagai riwayat.'
        );
    }

    public function test_pinjaman_baru_tetap_mendapat_jadwal_angsuran(): void
    {
        // Konsekuensi penting: karena pinjaman baru tanpa anggota, jadwal harus
        // tetap dibuat (jalur kelompok), bukan dibiarkan kosong.
        $this->assertMatchesRegularExpression(
            '/generateByLoan\s*\(\s*\$pinjaman\s*\)/',
            $this->metode,
            'Pinjaman hasil rescheduling wajib dibuatkan jadwal angsuran.'
        );
    }
}
