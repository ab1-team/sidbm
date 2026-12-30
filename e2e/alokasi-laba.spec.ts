import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

function artifactPath(projectName: string): string {
    fs.mkdirSync('/artifacts', { recursive: true });
    return path.join('/artifacts', projectName === 'mobile' ? 'mobile.png' : 'desktop.png');
}

test('Laporan Alokasi Laba memakai nama & saldo per kode akun COA 2.1.04.xx dan 2.1.05.xx', async ({ page }, testInfo) => {
    const response = await page.goto('/laporan/alokasi-laba');
    expect(response?.status()).toBe(200);

    await expect(page.locator('body')).toContainText('ALOKASI PEMBAGIAN LABA USAHA');
    await expect(page.locator('body')).toContainText('Alokasi Laba Usaha');

    // Item Alokasi Laba Usaha (2.1.04.xx): nama dan nominal dari rekening + saldo kode akun.
    const alokasiFixtures: Array<[string, string]> = [
        ['Kegiatan sosial kemasyarakatan dan bantu RTM', 'Rp. 150.00'],
        ['Pengembangan kapasitas kelompok SPP/UEP', 'Rp. 250.00'],
        ['Pelatihan masyarakat dan kelompok pemanfaat umum', 'Rp. 300.00'],
        ['Utang Laba untuk Peningkatan Kapasitas', 'Rp. 250.00'],
        ['Utang Laba untuk Dana Sosial', 'Rp. 150.00'],
    ];
    for (const [nama, nominal] of alokasiFixtures) {
        const row = page.locator('tr').filter({ hasText: nama });
        await expect(row).toHaveCount(1);
        await expect(row).toContainText(nominal);
    }

    // Item Laba Bagian Desa (2.1.05.xx): nama dan nominal dari rekening + saldo kode akun.
    const desaFixtures: Array<[string, string]> = [
        ['Bagian Desa Tembelanggunung', 'Rp. 500.00'],
        ['Bagian Desa Pamutuh', 'Rp. 700.00'],
    ];
    for (const [nama, nominal] of desaFixtures) {
        const row = page.locator('tr').filter({ hasText: nama });
        await expect(row).toHaveCount(1);
        await expect(row).toContainText(nominal);
    }

    // Tidak ada baris/saldo desa lama maupun total gabungan Laba Bagian Desa.
    await expect(page.locator('body')).not.toContainText('9,999');
    await expect(page.locator('body')).not.toContainText('Rp. 1,200.00');
    await expect(page.locator('tr').filter({ hasText: 'Jumlah' })).toHaveCount(2);

    const reportRows = await page.evaluate(() => {
        const tables = Array.from(document.querySelectorAll('main > table'));
        const report = tables[tables.length - 1] as HTMLTableElement;
        return Array.from(report.rows).map((row) => (row.textContent || '').replace(/\s+/g, ' ').trim());
    });

    const startDesa = reportRows.findIndex((text) => text.includes('Laba Bagian Desa'));
    const startDitahan = reportRows.findIndex((text, index) => index > startDesa && text.includes('LABA DITAHAN'));
    expect(startDesa).toBeGreaterThanOrEqual(0);
    expect(startDitahan).toBeGreaterThan(startDesa);

    const blokDesa = reportRows.slice(startDesa, startDitahan).filter((text) => text.length > 0);
    expect(blokDesa.length).toBe(3);
    expect(blokDesa[0]).toContain('Laba Bagian Desa');
    expect(blokDesa[1]).toContain('Bagian Desa Tembelanggunung Rp. 500.00');
    expect(blokDesa[2]).toContain('Bagian Desa Pamutuh Rp. 700.00');
    expect(blokDesa.join(' ')).not.toContain('Jumlah');
    expect(blokDesa.join(' ')).not.toContain('Pengembangan kapasitas kelompok SPP/UEP');

    // Perhitungan alokasi, laba ditahan, dan total tetap konsisten.
    const jumlahAlokasi = page.locator('tr').filter({ hasText: 'Jumlah' }).filter({ hasText: 'Rp. 1,100.00' });
    await expect(jumlahAlokasi).toHaveCount(1);
    const jumlahDitahan = page.locator('tr').filter({ hasText: 'Jumlah' }).filter({ hasText: 'Rp. 1,200.00' });
    await expect(jumlahDitahan).toHaveCount(1);
    await expect(page.locator('tr').filter({ hasText: 'Penambahan Modal DBM' })).toContainText('Rp. 1,000.00');
    await expect(page.locator('tr').filter({ hasText: 'Penambahan Investasi Usaha' })).toContainText('Rp. 150.00');
    await expect(page.locator('tr').filter({ hasText: 'Pendirian Unit Usaha' })).toContainText('Rp. 50.00');

    const totalRow = page.locator('tr').filter({ hasText: 'Total Alokasi Laba Usaha' });
    await expect(totalRow).toContainText('Rp. 3,500.00');

    await page.screenshot({ path: artifactPath(testInfo.project.name), fullPage: true });
});
