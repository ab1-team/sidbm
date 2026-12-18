<?php

namespace Tests\Unit;

use App\Utils\Keuangan;
use PHPUnit\Framework\TestCase;

class AnuitasBulananSajaTest extends TestCase
{
    public function test_anuitas_diizinkan_hanya_bulanan_pokok_dan_jasa(): void
    {
        $this->assertTrue(Keuangan::anuitasDiizinkan('1', '1'));
        $this->assertTrue(Keuangan::anuitasDiizinkan(1, 1));
        $this->assertFalse(Keuangan::anuitasDiizinkan('22', '1'));
        $this->assertFalse(Keuangan::anuitasDiizinkan('1', '8'));
        $this->assertFalse(Keuangan::anuitasDiizinkan('14', '1'));
        $this->assertFalse(Keuangan::anuitasDiizinkan(null, null));
    }
}
