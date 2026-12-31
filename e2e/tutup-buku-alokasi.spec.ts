import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

function artifactPath(projectName: string): string {
    fs.mkdirSync('/artifacts', { recursive: true });
    return path.join('/artifacts', projectName === 'mobile' ? 'tutup-buku-alokasi-mobile.png' : 'tutup-buku-alokasi-desktop.png');
}

test('Form alokasi laba mengikuti rekening 2.1.04.* dengan breakdown desa dan LABA DITAHAN utuh', async ({ page }, testInfo) => {
    const response = await page.goto('/transaksi/tutup-buku');
    expect(response?.status()).toBe(200);

    await expect(page.locator('body')).toContainText('Alokasi Laba Usaha');
    await expect(page.locator('body')).toContainText('Laba Ditahan');

    // Tidak ada input lama hardcoded masyarakat atau input akun untuk akun breakdown desa.
    await expect(page.locator('input[name="masyarakat[1]"]')).toHaveCount(0);
    await expect(page.locator('input[name="alokasi[2.1.04.02]"]')).toHaveCount(0);

    // Akun 2.1.04.* dinamis dari rekening: nama dan input per kode akun.
    const akun = [
        ['2.1.04.01', 'Kegiatan sosial kemasyarakatan dan bantuan RTM'],
        ['2.1.04.03', 'Pelatihan masyarakat dan kelompok pemanfaat umum'],
        ['2.1.04.05', 'Utang Laba untuk Peningkatan Kapasitas'],
        ['2.1.04.06', 'Utang Laba untuk Dana Sosial'],
    ];
    for (const [kode, nama] of akun) {
        await expect(page.locator(`input[name="alokasi[${kode}]"]`)).toHaveCount(1);
        await expect(page.locator('body')).toContainText(nama);
    }

    // Akun Utang Laba Bagian Desa: breakdown daftar desa lokasi, input per desa.
    await expect(page.locator('body')).toContainText('Utang Laba Bagian Desa');
    await expect(page.locator('tr').filter({ hasText: 'Bagian Desa Tembelanggunung' })).toHaveCount(1);
    await expect(page.locator('tr').filter({ hasText: 'Bagian Desa Pamutuh' })).toHaveCount(1);
    await expect(page.locator('input[name="desa[2001]"]')).toHaveCount(1);
    await expect(page.locator('input[name="desa[2002]"]')).toHaveCount(1);

    // LABA DITAHAN dipertahankan.
    await expect(page.locator('input[name="laba_ditahan"]')).toHaveValue('3500');
    await expect(page.locator('input[name="laba_ditahan[4]"]')).toHaveAttribute('readonly', '');
    await expect(page.locator('input[name="laba_ditahan[5]"]')).toHaveCount(1);
    await expect(page.locator('input[name="laba_ditahan[6]"]')).toHaveCount(1);

    const isi = async (selector: string, value: string) => {
        const input = page.locator(selector);
        await input.fill(value);
        await input.dispatchEvent('change');
    };

    await isi('input[name="alokasi[2.1.04.01]"]', '150');
    await isi('input[name="desa[2001]"]', '200');
    await isi('input[name="desa[2002]"]', '300');
    await isi('input[name="alokasi[2.1.04.03]"]', '300');
    await isi('input[name="alokasi[2.1.04.05]"]', '250');
    await isi('input[name="alokasi[2.1.04.06]"]', '150');

    // Nilai header per akun: akun biasa = input; Utang Laba Bagian Desa = SUM per desa.
    await expect(page.locator('[data-id="total_2_1_04_01"]')).toHaveText('150.00');
    await expect(page.locator('[data-id="total_2_1_04_02"]')).toHaveText('500.00');
    await expect(page.locator('[data-id="total_2_1_04_03"]')).toHaveText('300.00');
    await expect(page.locator('[data-id="total_2_1_04_05"]')).toHaveText('250.00');
    await expect(page.locator('[data-id="total_2_1_04_06"]')).toHaveText('150.00');

    // Total alokasi 1.350 => laba ditahan 3.500 - 1.350 = 2.150.
    await expect(page.locator('[data-id="total_laba_ditahan"]')).toHaveText('2,150.00');
    await expect(page.locator('#laba_ditahan')).toHaveValue('2150');
    await expect(page.locator('input[name="laba_ditahan[4]"]')).toHaveValue('2,150.00');

    const names = await page.evaluate(() => Array.from(
        document.querySelectorAll('#SimpanAlokasiLaba input')
    ).map((input) => (input as HTMLInputElement).name).filter(Boolean));
    expect(names).toContain('alokasi[2.1.04.01]');
    expect(names).toContain('desa[2001]');
    expect(names).toContain('laba_ditahan[4]');
    expect(names).not.toContain('alokasi[2.1.04.02]');

    await page.screenshot({ path: artifactPath(testInfo.project.name), fullPage: true });
});
